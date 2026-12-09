<?php
/** HospiConnect v3.0 — Impression A4 centralisée de tous les documents */
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
requireAuth();
if (!canAny(['documents.imprimer', 'caisse.gerer', 'consultation.faire', 'hospit.soigner'])) redirect(APP_URL . '/index.php?error=acces_refuse');
$db = getDB(); $type = $_GET['type'] ?? ''; $id = (int)($_GET['id'] ?? 0);
$one = function (string $sql, array $p = []) use ($db) { $s = $db->prepare($sql); $s->execute($p); return $s->fetch(); };
$all = function (string $sql, array $p = []) use ($db) { $s = $db->prepare($sql); $s->execute($p); return $s->fetchAll(); };
$d = fn(?string $x, string $f = 'd/m/Y') => $x ? date($f, strtotime($x)) : '—';
$e = 'sanitize';
$title = ''; $docType = null; $refId = $id; $pat = null; $body = ''; $sign = ''; $numbered = true; $landscape = false;
$patBlock = function (array $p) use ($e) { return '<table class="idt"><tr><td><b>Patient</b> : ' . $e(strtoupper($p['nom']) . ' ' . $p['prenom']) . '</td><td><b>IPP</b> : ' . $e($p['ipp']) . '</td></tr><tr><td><b>Né(e) le</b> : ' . date('d/m/Y', strtotime($p['date_naissance'])) . ' (' . ageFromDob($p['date_naissance']) . ')</td><td><b>Sexe</b> : ' . ($p['sexe'] === 'F' ? 'Féminin' : ($p['sexe'] === 'M' ? 'Masculin' : '—')) . '</td></tr>' . ($p['telephone'] ? '<tr><td colspan="2"><b>Tél.</b> : ' . $e($p['telephone']) . '</td></tr>' : '') . '</table>'; };
$sigMed = fn(?string $n) => '<div class="sig"><div>Le médecin' . ($n ? ' : <b>' . (preg_match('/^(dr|pr|docteur)\\b/i', $n) ? '' : 'Dr ') . $e($n) . '</b>' : '') . '</div><div class="box"></div><small>Signature et cachet</small></div>';
$sigAdm = fn() => '<div class="sig"><div>Le service administratif</div><div class="box"></div><small>Cachet et signature</small></div>';
$getP = fn(int $pid) => $one('SELECT * FROM patients WHERE id=?', [$pid]);
$tbl = function (array $head, array $rows, array $right = []) use ($e) { $h = '<table class="grid"><thead><tr>'; foreach ($head as $i => $x) $h .= '<th' . (in_array($i, $right) ? ' class="r"' : '') . '>' . $e($x) . '</th>'; $h .= '</tr></thead><tbody>'; foreach ($rows as $r) { $h .= '<tr>'; foreach ($r as $i => $c) $h .= '<td' . (in_array($i, $right) ? ' class="r"' : '') . '>' . $c . '</td>'; $h .= '</tr>'; } return $h . '</tbody></table>'; };

switch ($type) {
 case 'facture': case 'facture_sejour':
    $fl = $type === 'facture' ? $all('SELECT * FROM factures WHERE id=?', [$id]) : $all("SELECT * FROM factures WHERE hospit_id=? AND statut<>'annulee' ORDER BY id", [$id]);
    if (!$fl) exit('Facture introuvable'); $pat = $getP((int)$fl[0]['patient_id']); $title = 'FACTURE' . ($type === 'facture_sejour' ? ' DE SÉJOUR' : '');
    $docType = $type; $tot = $paye = 0; $rows = [];
    foreach ($fl as $f) { $tot += $f['total']; $paye += $f['montant_paye']; foreach ($all('SELECT * FROM facture_lignes WHERE facture_id=?', [$f['id']]) as $l) $rows[] = [$e($l['libelle']), $l['quantite'], money($l['prix_unitaire']), money($l['quantite'] * $l['prix_unitaire'])]; }
    $pays = []; foreach ($fl as $f) foreach ($all('SELECT * FROM paiements WHERE facture_id=? ORDER BY cree_le', [$f['id']]) as $pa) $pays[] = [$d($pa['cree_le'], 'd/m/Y H:i'), ['especes' => 'Espèces', 'orange_money' => 'Orange Money', 'mtn_momo' => 'MTN MoMo', 'carte' => 'Carte', 'autre' => 'Autre'][$pa['mode']] . ($pa['reference'] ? ' — réf. ' . $e($pa['reference']) : ''), money($pa['montant'])];
    $body = '<p>Facture n° <b>' . $e(implode(', ', array_column($fl, 'numero'))) . '</b> du ' . $d($fl[0]['cree_le']) . '</p>' . $patBlock($pat) . $tbl(['Désignation', 'Qté', 'Prix unitaire', 'Montant'], $rows, [1, 2, 3])
      . '<table class="tot"><tr><td>TOTAL</td><td class="r">' . money($tot) . '</td></tr><tr><td>Déjà payé</td><td class="r">' . money($paye) . '</td></tr><tr><td><b>RESTE À PAYER</b></td><td class="r"><b>' . money($tot - $paye) . '</b></td></tr></table>'
      . ($pays ? '<h4>Règlements</h4>' . $tbl(['Date', 'Mode', 'Montant'], $pays, [2]) : '') . ($tot - $paye <= 0 ? '<div class="stamp">ACQUITTÉE</div>' : '');
    $sign = $sigAdm(); $refId = (int)$fl[0]['id']; if ($type === 'facture_sejour') $refId = $id; break;

 case 'ordonnance':
    $o = $one('SELECT o.*, u.nom_complet medecin FROM ordonnances o LEFT JOIN users u ON u.id=o.medecin_id WHERE o.id=?', [$id]); if (!$o) exit('Introuvable');
    $pat = $getP((int)$o['patient_id']); $title = 'ORDONNANCE MÉDICALE'; $docType = 'ordonnance';
    $li = ''; foreach ($all('SELECT * FROM ordonnance_lignes WHERE ordonnance_id=?', [$id]) as $x) $li .= '<li><b>' . $e($x['medicament']) . '</b><br><small>' . $e($x['posologie'] ?? '') . ($x['duree'] ? ' — ' . $e($x['duree']) : '') . '</small></li>';
    $body = '<p>Date : ' . $d($o['cree_le']) . '</p>' . $patBlock($pat) . '<h3>Rp/</h3><ol class="rp">' . $li . '</ol>' . ($o['remarque'] ? '<p>' . $e($o['remarque']) . '</p>' : ''); $sign = $sigMed($o['medecin']); break;

 case 'certificat': case 'certificat_hospit':
    $c = $type === 'certificat' ? $one('SELECT * FROM certificats WHERE id=?', [$id]) : $one("SELECT * FROM certificats WHERE hospit_id=? AND type='hospitalisation' ORDER BY id DESC LIMIT 1", [$id]);
    if (!$c) exit('Certificat introuvable'); $pat = $getP((int)$c['patient_id']); $docType = 'certificat'; $refId = (int)$c['id']; $title = 'CERTIFICAT MÉDICAL';
    $med = $one('SELECT nom_complet FROM users WHERE id=?', [$c['medecin_id']])['nom_complet'] ?? null; $nom = strtoupper($pat['nom']) . ' ' . $pat['prenom'];
    $txt = '';
    if ($c['type'] === 'hospitalisation') { $h = $one('SELECT h.*, c.numero ch FROM hospitalisations h LEFT JOIN chambres c ON c.id=h.chambre_id WHERE h.id=?', [$c['hospit_id']]);
        $n = nuitsHospit($h['date_entree'], $h['date_sortie']);
        $txt = '<p>Je soussigné, docteur en médecine, certifie que <b>' . $e($nom) . '</b> a été hospitalisé(e) dans notre établissement :</p><table class="idt"><tr><td><b>Date d\'entrée</b> : ' . $d($h['date_entree'], 'd/m/Y à H:i') . '</td><td><b>Date de sortie</b> : ' . $d($h['date_sortie'], 'd/m/Y à H:i') . '</td></tr><tr><td colspan="2"><b>Durée du séjour</b> : ' . $n . ' nuit(s)' . ($h['ch'] ? ' — chambre ' . $e($h['ch']) : '') . '</td></tr></table>'; $rep = (int)$h['repos_jours']; $dr = $h['date_sortie']; }
    else { $txt = '<p>Je soussigné, docteur en médecine, certifie avoir examiné ce jour <b>' . $e($nom) . '</b>' . ($c['constat'] ? ' : ' . nl2br($e($c['constat'])) : '.') . '</p>'; $rep = (int)$c['repos_jours']; $dr = $c['date_debut_repos'] ?: $c['cree_le']; }
    if ($rep > 0) { $fin = date('d/m/Y', strtotime(substr($dr, 0, 10) . ' +' . ($rep - 1) . ' days')); $txt .= '<p class="big">Son état de santé nécessite un <b>repos médical de ' . $rep . ' jour' . ($rep > 1 ? 's' : '') . '</b>, du <b>' . $d($dr) . '</b> au <b>' . $fin . '</b> inclus.</p>'; }
    else $txt .= '<p class="big"><b>Aucun repos médical</b> n\'est prescrit.</p>';
    $body = $patBlock($pat) . $txt . '<p>Certificat établi à la demande de l\'intéressé(e) pour servir et valoir ce que de droit.</p><p>Fait à ' . $e(getParam('etab_ville', 'Douala')) . ', le ' . $d($c['cree_le']) . '.</p>'; $sign = $sigMed($med); break;

 case 'compte_rendu': case 'hospit_fiche':
    $h = $one('SELECT h.*, c.numero ch, cc.nom cat, u.nom_complet med FROM hospitalisations h LEFT JOIN chambres c ON c.id=h.chambre_id LEFT JOIN categories_chambre cc ON cc.id=c.categorie_id LEFT JOIN users u ON u.id=COALESCE(h.sortie_proposee_par,h.medecin_id) WHERE h.id=?', [$id]); if (!$h) exit('Introuvable');
    $pat = $getP((int)$h['patient_id']); $docType = $type === 'compte_rendu' ? 'compte_rendu' : null; $title = $type === 'compte_rendu' ? 'COMPTE RENDU D\'HOSPITALISATION' : 'FICHE DE SÉJOUR';
    $ts = ['guerison' => 'Guérison', 'amelioration' => 'Amélioration', 'transfert' => 'Transfert', 'contre_avis' => 'Sortie contre avis médical', 'deces' => 'Décès'];
    $body = $patBlock($pat) . '<table class="idt"><tr><td><b>Entrée</b> : ' . $d($h['date_entree'], 'd/m/Y H:i') . '</td><td><b>Sortie</b> : ' . $d($h['date_sortie'], 'd/m/Y H:i') . '</td></tr><tr><td><b>Chambre</b> : ' . $e($h['ch'] ?? '—') . ' (' . $e($h['cat'] ?? '') . ') lit ' . (int)$h['lit'] . '</td><td><b>Nuits</b> : ' . ($h['date_entree'] ? nuitsHospit($h['date_entree'], $h['date_sortie']) : 0) . '</td></tr></table>'
      . '<h4>Motif</h4><p>' . $e($h['motif'] ?? '—') . '</p><h4>Diagnostic d\'entrée</h4><p>' . nl2br($e($h['diagnostic_entree'] ?? '—')) . '</p>';
    $so = $all('SELECT s.*, u.nom_complet FROM soins_hospit s LEFT JOIN users u ON u.id=s.auteur_id WHERE hospit_id=? ORDER BY s.cree_le', [$id]);
    if ($so) $body .= '<h4>Évolution et soins</h4>' . $tbl(['Date', 'Type', 'Détail', 'Par'], array_map(fn($s) => [$d($s['cree_le'], 'd/m H:i'), $e($s['type']), $e($s['contenu']), $e($s['nom_complet'] ?? '')], $so));
    if ($type === 'compte_rendu') $body .= '<h4>Sortie : ' . $e($ts[$h['type_sortie']] ?? '—') . '</h4><p>' . nl2br($e($h['bilan_sortie'] ?? '')) . '</p>' . ($h['consignes'] ? '<h4>Consignes et traitement de sortie</h4><p>' . nl2br($e($h['consignes'])) . '</p>' : '') . '<p>Repos médical : <b>' . ((int)$h['repos_jours'] ?: 'aucun') . ((int)$h['repos_jours'] ? ' jour(s)' : '') . '</b></p>';
    $sign = $sigMed($h['med']); if (!$docType) $numbered = false; break;

 case 'resultats':
    $x = $one('SELECT * FROM examens_prescrits WHERE id=?', [$id]); if (!$x) exit('Introuvable'); $pat = $getP((int)$x['patient_id']); $title = 'RÉSULTATS D\'EXAMENS'; $docType = 'resultats';
    $rs = $all("SELECT e.*, u.nom_complet val FROM examens_prescrits e LEFT JOIN users u ON u.id=e.valide_par WHERE e.lot=? AND e.patient_id=? AND e.statut='valide'", [$x['lot'], $x['patient_id']]);
    $body = $patBlock($pat) . $tbl(['Examen', 'Résultat', 'Validé par'], array_map(fn($r) => [$e($r['libelle']), nl2br($e($r['resultat'])), $e($r['val'] ?? '')], $rs)); $sign = $sigMed($rs[0]['val'] ?? null); break;

 case 'carnet_vaccins':
    $pat = $getP($id); if (!$pat) exit('Introuvable'); $title = 'CARNET DE VACCINATION'; $docType = 'carnet';
    $vs = $all('SELECT vc.*, v.nom, v.nb_doses FROM vaccinations vc JOIN vaccins_catalogue v ON v.id=vc.vaccin_id WHERE vc.patient_id=? ORDER BY vc.date_vaccin', [$id]); $refId = $id;
    $body = $patBlock($pat) . $tbl(['Date', 'Vaccin', 'Dose', 'N° lot', 'Prochaine dose'], array_map(fn($v) => [$d($v['date_vaccin']), $e($v['nom']), $v['dose_num'] . '/' . $v['nb_doses'], $e($v['lot'] ?? ''), $d($v['prochaine_dose'])], $vs)); $sign = $sigAdm(); break;

 case 'convocation':
    $r = $one('SELECT r.*, s.nom_service, u.nom_complet med FROM rendez_vous r LEFT JOIN services s ON s.id=r.service_id LEFT JOIN users u ON u.id=r.medecin_id WHERE r.id=?', [$id]); if (!$r || !$r['patient_id']) exit('Introuvable');
    $pat = $getP((int)$r['patient_id']); $title = 'CONVOCATION / RENDEZ-VOUS'; $docType = 'convocation';
    $body = $patBlock($pat) . '<p class="big">Vous avez rendez-vous le <b>' . $d($r['date_rdv'], 'd/m/Y à H:i') . '</b>' . ($r['nom_service'] ? ' — service <b>' . $e($r['nom_service']) . '</b>' : '') . ($r['med'] ? ' avec le Dr ' . $e($r['med']) : '') . '.</p><p>Motif : ' . $e($r['motif'] ?? '—') . '</p><p>Merci de vous présenter 15 minutes avant l\'heure, muni(e) de cette convocation.</p>'; $sign = $sigAdm(); break;

 case 'etat_caisse':
    if (!can('caisse.gerer')) exit('Accès refusé'); $jour = $_GET['date'] ?? date('Y-m-d'); $title = 'ÉTAT DE CAISSE DU ' . $d($jour); $numbered = false;
    $ps = $all('SELECT pa.*, f.numero, p.nom, p.prenom, u.nom_complet FROM paiements pa JOIN factures f ON f.id=pa.facture_id JOIN patients p ON p.id=f.patient_id LEFT JOIN users u ON u.id=pa.recu_par WHERE DATE(pa.cree_le)=? ORDER BY pa.cree_le', [$jour]);
    $lbl = ['especes' => 'Espèces', 'orange_money' => 'Orange Money', 'mtn_momo' => 'MTN MoMo', 'carte' => 'Carte', 'autre' => 'Autre']; $par = []; $tot = 0; foreach ($ps as $x) { $par[$x['mode']] = ($par[$x['mode']] ?? 0) + $x['montant']; $tot += $x['montant']; }
    $body = $tbl(['Heure', 'Facture', 'Patient', 'Mode', 'Montant', 'Encaissé par'], array_map(fn($x) => [$d($x['cree_le'], 'H:i'), $e($x['numero']), $e($x['nom'] . ' ' . $x['prenom']), $lbl[$x['mode']], money($x['montant']), $e($x['nom_complet'] ?? '')], $ps), [4]) . '<table class="tot">' . implode('', array_map(fn($k, $v) => '<tr><td>' . $lbl[$k] . '</td><td class="r">' . money($v) . '</td></tr>', array_keys($par), $par)) . '<tr><td><b>TOTAL ENCAISSÉ</b></td><td class="r"><b>' . money($tot) . '</b></td></tr></table>'; $sign = $sigAdm(); break;

 case 'fiche_patient':
    $pat = $getP($id); if (!$pat) exit('Introuvable'); $title = 'FICHE PATIENT — ' . (isset($_GET['full']) ? 'DOSSIER COMPLET' : 'DERNIÈRE VISITE'); $numbered = false; $full = isset($_GET['full']);
    $body = $patBlock($pat) . ($pat['groupe_sanguin'] ? '<p><b>Groupe sanguin</b> : ' . $e($pat['groupe_sanguin']) . '</p>' : '');
    $an = $all('SELECT * FROM antecedents WHERE patient_id=? AND actif=1 ORDER BY type', [$id]);
    if ($an) $body .= '<h4>Antécédents et allergies</h4>' . $tbl(['Type', 'Libellé', 'Détails'], array_map(fn($a) => [$e($a['type']), '<b>' . $e($a['libelle']) . '</b>', $e($a['details'] ?? '')], $an));
    $cs = $all('SELECT c.*, u.nom_complet med FROM consultations c LEFT JOIN users u ON u.id=c.medecin_id WHERE c.patient_id=? ORDER BY c.cree_le DESC' . ($full ? '' : ' LIMIT 1'), [$id]);
    foreach ($cs as $c) { $body .= '<h4>Consultation du ' . $d($c['cree_le'], 'd/m/Y H:i') . ' — Dr ' . $e($c['med'] ?? '') . '</h4><p><b>Motif</b> : ' . $e($c['motif'] ?? '') . '<br><b>Diagnostic</b> : ' . $e($c['diagnostic'] ?? '—') . '<br><b>Conduite à tenir</b> : ' . $e($c['conduite'] ?? '—') . '</p>';
        foreach ($all('SELECT ol.* FROM ordonnance_lignes ol JOIN ordonnances o ON o.id=ol.ordonnance_id WHERE o.consultation_id=?', [$c['id']]) as $m) $body .= '<div class="li">• ' . $e($m['medicament']) . ' — ' . $e($m['posologie'] ?? '') . ' ' . $e($m['duree'] ?? '') . '</div>'; }
    $ks = $all('SELECT * FROM constantes WHERE patient_id=? ORDER BY cree_le DESC LIMIT ' . ($full ? 5 : 1), [$id]);
    if ($ks) $body .= '<h4>Constantes</h4>' . $tbl(['Date', 'Tension', 'T°', 'Pouls', 'SpO₂', 'Poids'], array_map(fn($k) => [$d($k['cree_le'], 'd/m/Y H:i'), $k['tension_sys'] ? $k['tension_sys'] . '/' . $k['tension_dia'] : '—', $k['temperature'] ?? '—', $k['pouls'] ?? '—', $k['spo2'] ?? '—', $k['poids'] ?? '—'], $ks));
    $hs = $all("SELECT h.*, c.numero ch FROM hospitalisations h LEFT JOIN chambres c ON c.id=h.chambre_id WHERE h.patient_id=? AND h.statut IN ('en_cours','sortie_proposee','sortie_validee') ORDER BY h.date_entree DESC" . ($full ? '' : ' LIMIT 1'), [$id]);
    if ($hs) $body .= '<h4>Hospitalisation</h4>' . $tbl(['Entrée', 'Sortie', 'Chambre', 'Motif', 'Repos'], array_map(fn($h) => [$d($h['date_entree']), $d($h['date_sortie']), $e($h['ch'] ?? ''), $e($h['motif'] ?? ''), (int)$h['repos_jours'] . ' j'], $hs));
    $ex = $all("SELECT * FROM examens_prescrits WHERE patient_id=? AND statut='valide' ORDER BY cree_le DESC LIMIT " . ($full ? 20 : 5), [$id]);
    if ($ex) $body .= '<h4>Examens validés</h4>' . $tbl(['Date', 'Examen', 'Résultat'], array_map(fn($x) => [$d($x['cree_le']), $e($x['libelle']), $e($x['resultat'] ?? '')], $ex));
    $vs = $all('SELECT vc.*, v.nom FROM vaccinations vc JOIN vaccins_catalogue v ON v.id=vc.vaccin_id WHERE vc.patient_id=? ORDER BY vc.date_vaccin DESC LIMIT 10', [$id]);
    if ($vs) $body .= '<h4>Vaccinations</h4>' . $tbl(['Date', 'Vaccin', 'Dose', 'Prochaine'], array_map(fn($v) => [$d($v['date_vaccin']), $e($v['nom']), $v['dose_num'], $d($v['prochaine_dose'])], $vs));
    $sign = $sigAdm(); break;

 default: http_response_code(404); exit('Type de document inconnu');
}

[$num, $code, $nb, $dup] = $docType ? docEmis($docType, $refId, $pat['id'] ?? null) : [null, null, 1, false];
auditLog('IMPRESSION_DOCUMENT', $id, 'documents', ['type' => $type, 'numero' => $num]);
$verifUrl = $code ? APP_URL . '/verifier.php?code=' . $code : '';
$adr = array_filter([getParam('etab_adresse'), getParam('etab_tel') ? 'Tél. ' . getParam('etab_tel') : '', getParam('etab_email')]);
?><!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><title><?= $e($title) ?></title>
<style>
@page{size:A4;margin:14mm 14mm 16mm}
*{box-sizing:border-box}body{font:12.5px/1.45 Arial,Helvetica,sans-serif;color:#111;margin:0;background:#eee}
.page{width:210mm;min-height:297mm;margin:0 auto;background:#fff;padding:14mm;position:relative}
.head{display:flex;align-items:center;gap:14px;border-bottom:3px solid #1A3A5C;padding-bottom:8px;margin-bottom:12px}.head img{height:64px}.head h1{margin:0;font-size:20px;color:#1A3A5C}.head small{color:#555;display:block}
.titre{text-align:center;font-size:17px;font-weight:bold;letter-spacing:1px;margin:10px 0;color:#1A3A5C}
.meta{display:flex;justify-content:space-between;font-size:11px;color:#444;margin-bottom:8px}.badge{border:2px solid #b00;color:#b00;padding:1px 8px;font-weight:bold;transform:rotate(-3deg);display:inline-block}
.idt{width:100%;border:1px solid #bbb;border-collapse:collapse;margin:6px 0 10px}.idt td{padding:4px 8px;border:1px solid #ddd}
.grid{width:100%;border-collapse:collapse;margin:6px 0}.grid th{background:#1A3A5C;color:#fff;padding:4px 6px;text-align:left;font-size:11.5px}.grid td{border-bottom:1px solid #ccc;padding:4px 6px;vertical-align:top}.r{text-align:right!important}
.tot{margin:8px 0 8px auto;min-width:260px;border-collapse:collapse}.tot td{padding:3px 8px;border-bottom:1px solid #ddd}
h4{margin:12px 0 3px;color:#1A3A5C;border-bottom:1px solid #ccc;font-size:13px}h3{margin:8px 0}.big{font-size:15px;margin:14px 0}.rp li{font-size:15px;margin-bottom:8px}.li{margin-left:10px}
.sig{float:right;text-align:center;width:230px;margin-top:24px}.sig .box{height:70px;border-bottom:1px solid #888}
.stamp{position:absolute;right:30mm;top:110mm;border:4px solid #1a8a3a;color:#1a8a3a;font-size:30px;font-weight:bold;padding:4px 16px;transform:rotate(-12deg);opacity:.35}
.foot{position:absolute;left:14mm;right:14mm;bottom:10mm;display:flex;justify-content:space-between;align-items:flex-end;border-top:1px solid #aaa;padding-top:5px;font-size:10px;color:#555}
.noprint{position:fixed;top:10px;right:10px;z-index:9}.noprint button,.noprint a{padding:8px 14px;border:0;border-radius:6px;background:#1A3A5C;color:#fff;font-size:14px;cursor:pointer;text-decoration:none;margin-left:4px}
@media print{body{background:#fff}.page{margin:0;padding:0;width:auto;min-height:auto}.noprint{display:none}.foot{position:fixed;left:0;right:0;bottom:0}}
</style></head><body>
<div class="noprint"><button onclick="window.print()">🖨 Imprimer (A4)</button><a href="javascript:history.back()">Retour</a></div>
<div class="page">
<div class="head"><img src="<?= logoUrl() ?>" alt=""><div><h1><?= $e(APP_ETABLISSEMENT) ?></h1><small><?= $e(implode(' · ', $adr)) ?></small></div></div>
<div class="titre"><?= $e($title) ?></div>
<div class="meta"><span><?= $num ? 'N° <b>' . $e($num) . '</b>' : '' ?></span><span><?= $dup ? '<span class="badge">DUPLICATA — impression n°' . $nb . '</span>' : ($num ? '<span class="badge" style="border-color:#1a8a3a;color:#1a8a3a">ORIGINAL</span>' : '') ?></span><span>Imprimé le <?= date('d/m/Y H:i') ?></span></div>
<?= $body ?><?= $sign ?><div style="clear:both"></div>
<div class="foot"><div><?= $e(APP_ETABLISSEMENT) ?> — document généré par <?= $e(APP_NAME) ?><?= $code ? '<br>Code de vérification : <b>' . $e($code) . '</b><br>' . $e($verifUrl) : '' ?></div><?php if ($code): ?><div id="qr"></div><?php endif; ?></div>
</div>
<?php if ($code): ?><script src="<?= APP_URL ?>/assets/vendor/qrcode.min.js"></script><script>new QRCode(document.getElementById('qr'),{text:<?= json_encode($verifUrl) ?>,width:64,height:64});</script><?php endif; ?>
<?php if (isset($_GET['auto'])): ?><script>window.onload=function(){setTimeout(function(){window.print()},400)}</script><?php endif; ?>
</body></html>
