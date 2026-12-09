<?php
/**
 * HospiConnect v2.0 - Fonctions "gestion de clinique"
 * (chargé automatiquement à la fin de functions.php)
 */

// ─── Paramètres & modules activables ─────────────────────────────────────────

function getParam(string $cle, string $defaut = ''): string {
    return (string)($GLOBALS['HC_PARAMS'][$cle] ?? $defaut);
}

function setParam(string $cle, string $valeur): void {
    getDB()->prepare('INSERT INTO parametres (cle,valeur) VALUES (?,?) ON DUPLICATE KEY UPDATE valeur=VALUES(valeur)')->execute([$cle, $valeur]);
    $GLOBALS['HC_PARAMS'][$cle] = $valeur;
}

function moduleActif(string $module): bool {
    return getParam('mod_' . $module, '1') === '1';
}

/** URL du logo (personnalisable dans Paramètres) */
function logoUrl(): string {
    $f = getParam('logo_file', '');
    if ($f !== '' && is_file(ASSETS_PATH . '/img/' . $f)) return APP_URL . '/assets/img/' . $f . '?v=' . filemtime(ASSETS_PATH . '/img/' . $f);
    return APP_URL . '/assets/img/logo_clinique.png';
}

function money(int|float $n): string {
    return number_format((float)$n, 0, ',', ' ') . ' ' . getParam('devise', 'FCFA');
}

function newToken(int $len = 20): string {
    return substr(bin2hex(random_bytes(16)), 0, $len);
}

/** Page d'accueil selon le rôle */
function homeForRole(string $role): string {
    return match ($role) {
        'superadmin', 'admin' => APP_URL . '/modules/admin/dashboard.php',
        'medecin_chef'        => APP_URL . '/modules/medecin/chef.php',
        'secretaire'          => APP_URL . '/modules/secretariat/dashboard.php',
        'medecin'             => APP_URL . '/modules/medecin/dashboard.php',
        'infirmier'           => APP_URL . '/modules/infirmier/dashboard.php',
        default               => APP_URL . '/index.php',
    };
}

// ─── Âge ─────────────────────────────────────────────────────────────────────

function ageFromDob(string $dob): string {
    try {
        $d = new DateTime($dob);
        $a = $d->diff(new DateTime());
        if ($a->y >= 2) return $a->y . ' ans';
        return ($a->y * 12 + $a->m) . ' mois';
    } catch (\Throwable $e) { return ''; }
}

// ─── Triage : priorité suggérée à partir des constantes ──────────────────────

/**
 * Retourne [priorite, [raisons]] selon des seuils cliniques simples.
 * Ces seuils sont une AIDE à la décision, l'infirmier garde la main.
 */
function triagePriorite(array $c): array {
    $raisons = [];
    $niveau  = 0; // 0 standard, 1 prioritaire, 2 urgence
    $up = function (int $n, string $txt) use (&$niveau, &$raisons) { $niveau = max($niveau, $n); $raisons[] = $txt; };

    if (($c['spo2'] ?? null) !== null) {
        if ($c['spo2'] < 90) $up(2, "SpO₂ {$c['spo2']} % (< 90)");
        elseif ($c['spo2'] < 94) $up(1, "SpO₂ {$c['spo2']} % (< 94)");
    }
    if (($c['temperature'] ?? null) !== null) {
        if ($c['temperature'] >= 40 || $c['temperature'] < 35) $up(2, "Température {$c['temperature']} °C");
        elseif ($c['temperature'] >= 38.5) $up(1, "Fièvre {$c['temperature']} °C");
    }
    if (($c['tension_sys'] ?? null) !== null) {
        if ($c['tension_sys'] >= 180 || $c['tension_sys'] < 80) $up(2, "Tension systolique {$c['tension_sys']}");
        elseif ($c['tension_sys'] >= 160 || $c['tension_sys'] < 90) $up(1, "Tension systolique {$c['tension_sys']}");
    }
    if (($c['pouls'] ?? null) !== null) {
        if ($c['pouls'] >= 140 || $c['pouls'] < 40) $up(2, "Pouls {$c['pouls']}");
        elseif ($c['pouls'] >= 120 || $c['pouls'] < 50) $up(1, "Pouls {$c['pouls']}");
    }
    if (($c['freq_resp'] ?? null) !== null) {
        if ($c['freq_resp'] >= 30 || $c['freq_resp'] < 8) $up(2, "Fréquence respiratoire {$c['freq_resp']}");
        elseif ($c['freq_resp'] >= 24) $up(1, "Fréquence respiratoire {$c['freq_resp']}");
    }
    if (($c['glycemie'] ?? null) !== null) {
        if ($c['glycemie'] < 0.5 || $c['glycemie'] >= 4) $up(2, "Glycémie {$c['glycemie']} g/L");
        elseif ($c['glycemie'] < 0.7 || $c['glycemie'] >= 2.5) $up(1, "Glycémie {$c['glycemie']} g/L");
    }
    return [['standard', 'prioritaire', 'urgence'][$niveau], $raisons];
}

function imc(?float $poids, ?int $taille): ?float {
    if (!$poids || !$taille) return null;
    return round($poids / (($taille / 100) ** 2), 1);
}

// ─── Temps d'attente estimé (basé sur les durées réelles) ────────────────────

function dureeMoyenneConsultation(int $serviceId): int {
    $st = getDB()->prepare("
        SELECT AVG(TIMESTAMPDIFF(MINUTE, appele_le, termine_le))
        FROM tickets
        WHERE service_id=? AND statut_ticket='termine' AND appele_le IS NOT NULL AND termine_le IS NOT NULL
          AND termine_le >= NOW() - INTERVAL 30 DAY
          AND TIMESTAMPDIFF(MINUTE, appele_le, termine_le) BETWEEN 1 AND 120
    ");
    $st->execute([$serviceId]);
    $v = $st->fetchColumn();
    return $v ? max(3, (int)round($v)) : 10; // 10 min par défaut tant qu'on n'a pas d'historique
}

/** Position (1 = prochain) d'un ticket dans sa file + estimation en minutes */
function positionEtAttente(array $ticket): array {
    $db = getDB();
    $st = $db->prepare("
        SELECT COUNT(*) FROM tickets
        WHERE service_id=? AND statut_ticket='en_attente' AND DATE(cree_le)=DATE(?) AND id<>?
          AND ( FIELD(niveau_priorite,'urgence','prioritaire','standard') < FIELD(?,'urgence','prioritaire','standard')
             OR (niveau_priorite=? AND cree_le < ?) )
    ");
    $st->execute([$ticket['service_id'], $ticket['cree_le'], $ticket['id'],
                  $ticket['niveau_priorite'], $ticket['niveau_priorite'], $ticket['cree_le']]);
    $avant = (int)$st->fetchColumn();
    $duree = dureeMoyenneConsultation((int)$ticket['service_id']);
    return ['position' => $avant + 1, 'avant' => $avant, 'minutes' => ($avant + 1) * $duree, 'duree_moy' => $duree];
}

// ─── SMS & WhatsApp ──────────────────────────────────────────────────────────

/** Normalise un numéro camerounais → 2376XXXXXXXX (sans +) */
function normalizePhone(string $tel): string {
    $t = preg_replace('/\D+/', '', $tel);
    if (strlen($t) === 9) return '237' . $t;          // 6XXXXXXXX
    if (str_starts_with($t, '00')) $t = substr($t, 2);
    return $t;
}

function whatsappLink(string $tel, string $message): string {
    return 'https://wa.me/' . normalizePhone($tel) . '?text=' . rawurlencode($message);
}

/**
 * Envoi SMS selon SMS_PROVIDER (config.php) : 'log' (simulation), 'twilio' ou 'http'.
 * Dans tous les cas, l'envoi est tracé dans sms_logs.
 */
function sendSms(string $tel, string $message, int $patientId = 0, int $ticketId = 0, string $type = 'autre'): bool {
    if (!moduleActif('sms') || trim($tel) === '') return false;
    $to = normalizePhone($tel);
    $provider = defined('SMS_PROVIDER') ? SMS_PROVIDER : 'log';
    $statut = 'simule';

    try {
        if ($provider === 'twilio') {
            $ch = curl_init('https://api.twilio.com/2010-04-01/Accounts/' . SMS_API_USER . '/Messages.json');
            curl_setopt_array($ch, [
                CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
                CURLOPT_USERPWD => SMS_API_USER . ':' . SMS_API_KEY,
                CURLOPT_POSTFIELDS => http_build_query(['To' => '+' . $to, 'From' => SMS_SENDER, 'Body' => $message]),
            ]);
            curl_exec($ch);
            $statut = (curl_getinfo($ch, CURLINFO_HTTP_CODE) < 300) ? 'envoye' : 'echec';
            curl_close($ch);
        } elseif ($provider === 'http') {
            // Passerelle générique : SMS_API_URL contient {to} et {msg} (et éventuellement {key})
            $url = str_replace(['{to}', '{msg}', '{key}', '{sender}'],
                [urlencode($to), urlencode($message), urlencode(SMS_API_KEY), urlencode(SMS_SENDER)], SMS_API_URL);
            $ctx = stream_context_create(['http' => ['timeout' => 10, 'ignore_errors' => true]]);
            $r = @file_get_contents($url, false, $ctx);
            $statut = ($r !== false) ? 'envoye' : 'echec';
        }
    } catch (\Throwable $e) {
        error_log('[HospiConnect] SMS : ' . $e->getMessage());
        $statut = 'echec';
    }

    try {
        getDB()->prepare('INSERT INTO sms_logs (patient_id,ticket_id,telephone,message,type,statut) VALUES (?,?,?,?,?,?)')
               ->execute([$patientId ?: null, $ticketId ?: null, $to, mb_substr($message, 0, 500), $type, $statut]);
    } catch (\Throwable $e) {}
    return $statut !== 'echec';
}

/** Lien public de suivi d'un ticket */
function suiviUrl(string $token): string {
    return APP_URL . '/suivi.php?t=' . $token;
}

/** Notifie par SMS/email le patient qui passera bientôt (2e de la file) */
function notifierProchainEnLigne(int $serviceId): void {
    if (!moduleActif('sms')) return;
    $db = getDB();
    $st = $db->prepare("
        SELECT t.id, t.numero_ticket, t.token_suivi, t.patient_id, p.nom, p.prenom, p.telephone, p.email
        FROM tickets t JOIN patients p ON p.id=t.patient_id
        WHERE t.service_id=? AND t.statut_ticket='en_attente' AND DATE(t.cree_le)=CURDATE() AND t.notifie_bientot=0
        ORDER BY FIELD(t.niveau_priorite,'urgence','prioritaire','standard'), t.cree_le ASC
        LIMIT 1 OFFSET 1
    ");
    $st->execute([$serviceId]);
    $t = $st->fetch();
    if (!$t) return;

    $msg = APP_ETABLISSEMENT . " : {$t['prenom']}, votre tour approche (ticket {$t['numero_ticket']}). "
         . "Merci de revenir en salle d'attente. Suivi : " . suiviUrl($t['token_suivi']);
    $ok = false;
    if ($t['telephone']) $ok = sendSms($t['telephone'], $msg, $t['patient_id'], $t['id'], 'bientot');
    if (!$ok && $t['email']) {
        $ok = sendEmail($t['email'], APP_ETABLISSEMENT . ' - Votre tour approche',
            '<p>' . htmlspecialchars($msg) . '</p>', $t['id'], $t['patient_id'], 'autre');
    }
    if ($ok) $db->prepare('UPDATE tickets SET notifie_bientot=1 WHERE id=?')->execute([$t['id']]);
}

// ─── Facturation ─────────────────────────────────────────────────────────────

function generateFactureNumero(): string {
    $db = getDB();
    $pref = 'FAC-' . date('Ymd') . '-';
    $st = $db->prepare("SELECT COUNT(*) FROM factures WHERE numero LIKE ?");
    $st->execute([$pref . '%']);
    return $pref . str_pad((string)((int)$st->fetchColumn() + 1), 3, '0', STR_PAD_LEFT);
}

/** Crée une facture à partir de lignes [[libelle, qte, prix], ...] — retourne l'id */
function creerFacture(int $patientId, array $lignes, ?int $ticketId = null, ?int $serviceId = null, ?int $medecinId = null): int {
    $db = getDB();
    $total = 0;
    foreach ($lignes as $l) $total += (int)$l[1] * (int)$l[2];
    $db->prepare('INSERT INTO factures (numero,patient_id,ticket_id,service_id,medecin_id,total,cree_par) VALUES (?,?,?,?,?,?,?)')
       ->execute([generateFactureNumero(), $patientId, $ticketId, $serviceId, $medecinId, $total, $_SESSION['user_id'] ?? null]);
    $fid = (int)$db->lastInsertId();
    $ins = $db->prepare('INSERT INTO facture_lignes (facture_id,libelle,quantite,prix_unitaire) VALUES (?,?,?,?)');
    foreach ($lignes as $l) $ins->execute([$fid, $l[0], (int)$l[1], (int)$l[2]]);
    auditLog('CREATION_FACTURE', $fid, 'factures', ['total' => $total]);
    return $fid;
}

function statutFactureBadge(string $s): string {
    $m = ['impayee' => 'danger', 'partielle' => 'warning text-dark', 'payee' => 'success', 'annulee' => 'secondary'];
    $l = ['impayee' => 'Impayée', 'partielle' => 'Partielle', 'payee' => 'Payée', 'annulee' => 'Annulée'];
    return '<span class="badge bg-' . ($m[$s] ?? 'secondary') . '">' . ($l[$s] ?? $s) . '</span>';
}


// ─── v3 : hospitalisation, paiements, documents ─────────────────────────────

/** Après un paiement : débloque les examens dont la facture est soldée */
function onFacturePayee(int $fid): void {
    $db = getDB();
    $st = $db->prepare('SELECT statut FROM factures WHERE id=?'); $st->execute([$fid]);
    if ($st->fetchColumn() === 'payee') {
        $db->prepare("UPDATE examens_prescrits SET statut='paye' WHERE facture_id=? AND statut='prescrit'")->execute([$fid]);
    }
}

/** Nombre de nuits facturables (minimum 1) */
function nuitsHospit(string $entree, ?string $sortie = null): int {
    $a = new DateTime(substr($entree, 0, 10)); $b = new DateTime(substr($sortie ?? date('Y-m-d'), 0, 10));
    return max(1, (int)$a->diff($b)->days);
}

/** Solde restant dû sur toutes les factures d'un séjour */
function hospitSolde(int $hid): int {
    $st = getDB()->prepare("SELECT COALESCE(SUM(total-montant_paye),0) FROM factures WHERE hospit_id=? AND statut<>'annulee'");
    $st->execute([$hid]); return (int)$st->fetchColumn();
}

/** Facture « ouverte » du séjour (créée au besoin) */
function factureSejour(int $hid, int $patientId): int {
    $db = getDB();
    $st = $db->prepare("SELECT id FROM factures WHERE hospit_id=? AND statut IN ('impayee','partielle') ORDER BY id LIMIT 1"); $st->execute([$hid]);
    if ($id = $st->fetchColumn()) return (int)$id;
    $db->prepare('INSERT INTO factures (numero,patient_id,hospit_id,total,cree_par) VALUES (?,?,?,0,?)')->execute([generateFactureNumero(), $patientId, $hid, $_SESSION['user_id'] ?? null]);
    return (int)$db->lastInsertId();
}

/** Ajoute une ligne à une facture et recalcule le total / statut */
function ajouterLigneFacture(int $fid, string $libelle, int $qte, int $pu): void {
    $db = getDB();
    $db->prepare('INSERT INTO facture_lignes (facture_id,libelle,quantite,prix_unitaire) VALUES (?,?,?,?)')->execute([$fid, $libelle, $qte, $pu]);
    recalcFacture($fid);
}
function recalcFacture(int $fid): void {
    $db = getDB();
    $db->prepare('UPDATE factures f SET total=(SELECT COALESCE(SUM(quantite*prix_unitaire),0) FROM facture_lignes WHERE facture_id=f.id) WHERE id=?')->execute([$fid]);
    $db->prepare("UPDATE factures SET statut=CASE WHEN statut='annulee' THEN 'annulee' WHEN montant_paye>=total AND total>0 THEN 'payee' WHEN montant_paye>0 THEN 'partielle' ELSE 'impayee' END WHERE id=?")->execute([$fid]);
}

/** Numéro et code de vérification d'un document imprimable. Retourne [numero, code, nb_impressions, estDuplicata] */
function docEmis(string $type, int $refId, ?int $patientId): array {
    $db = getDB();
    $st = $db->prepare('SELECT * FROM documents_emis WHERE type=? AND ref_id=?'); $st->execute([$type, $refId]); $d = $st->fetch();
    if ($d) {
        $db->prepare('UPDATE documents_emis SET nb_impressions=nb_impressions+1, derniere_impression=NOW() WHERE id=?')->execute([$d['id']]);
        return [$d['numero'], $d['code_verif'], $d['nb_impressions'] + 1, true];
    }
    $code = strtoupper(substr(bin2hex(random_bytes(5)), 0, 10));
    $db->prepare('INSERT INTO documents_emis (type,ref_id,patient_id,code_verif,emis_par,derniere_impression) VALUES (?,?,?,?,?,NOW())')->execute([$type, $refId, $patientId, $code, $_SESSION['user_id'] ?? null]);
    $id = (int)$db->lastInsertId();
    $num = strtoupper(substr($type, 0, 3)) . '-' . date('Y') . '-' . str_pad((string)$id, 5, '0', STR_PAD_LEFT);
    $db->prepare('UPDATE documents_emis SET numero=? WHERE id=?')->execute([$num, $id]);
    return [$num, $code, 1, false];
}

/** Enregistre un paiement et met à jour la facture. Retourne le montant réellement encaissé. */
function enregistrerPaiement(int $fid, int $montant, string $mode = 'especes', ?string $ref = null): int {
    $db = getDB();
    $st = $db->prepare('SELECT * FROM factures WHERE id=?'); $st->execute([$fid]); $f = $st->fetch();
    if (!$f || $f['statut'] === 'annulee') return 0;
    $m = min($montant, max(0, (int)$f['total'] - (int)$f['montant_paye']));
    if ($m <= 0) return 0;
    if (!in_array($mode, ['especes', 'orange_money', 'mtn_momo', 'carte', 'autre'], true)) $mode = 'especes';
    $db->prepare('INSERT INTO paiements (facture_id,montant,mode,reference,recu_par) VALUES (?,?,?,?,?)')->execute([$fid, $m, $mode, $ref, $_SESSION['user_id'] ?? null]);
    $db->prepare('UPDATE factures SET montant_paye=montant_paye+? WHERE id=?')->execute([$m, $fid]);
    recalcFacture($fid); onFacturePayee($fid);
    auditLog('PAIEMENT', $fid, 'factures', ['montant' => $m, 'mode' => $mode]);
    return $m;
}

/** Met à jour (ou crée) la ligne « Chambre » du séjour avec le nombre de nuits courant */
function majLigneChambre(array $h): void {
    if (!$h['chambre_id'] || !$h['date_entree']) return;
    $db = getDB();
    $r = $db->prepare('SELECT c.numero, cc.nom, cc.prix_nuit FROM chambres c JOIN categories_chambre cc ON cc.id=c.categorie_id WHERE c.id=?'); $r->execute([$h['chambre_id']]); $r = $r->fetch();
    if (!$r) return;
    $n = nuitsHospit($h['date_entree'], $h['date_sortie']);
    $fx = $db->prepare("SELECT f.id FROM factures f JOIN facture_lignes l ON l.facture_id=f.id WHERE f.hospit_id=? AND f.statut<>'annulee' AND l.libelle LIKE 'Chambre %' LIMIT 1");
    $fx->execute([$h['id']]);
    $fid = (int)($fx->fetchColumn() ?: factureSejour((int)$h['id'], (int)$h['patient_id'])); // on met à jour la facture qui porte déjà la ligne chambre
    $db->prepare("DELETE FROM facture_lignes WHERE facture_id=? AND libelle LIKE 'Chambre %'")->execute([$fid]);
    ajouterLigneFacture($fid, 'Chambre ' . $r['numero'] . ' (' . $r['nom'] . ')', $n, (int)$r['prix_nuit']);
}
