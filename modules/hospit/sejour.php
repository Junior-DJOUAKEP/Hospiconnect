<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
requireAuth(); requireModule('hospitalisation'); requirePerm('hospit.voir');
$db = getDB(); $user = currentUser(); $hid = (int)($_GET['id'] ?? 0); $msg = $err = '';
function loadH(PDO $db, int $id) { $s = $db->prepare("SELECT h.*, c.numero chambre, cc.nom categorie, cc.prix_nuit FROM hospitalisations h LEFT JOIN chambres c ON c.id=h.chambre_id LEFT JOIN categories_chambre cc ON cc.id=c.categorie_id WHERE h.id=?"); $s->execute([$id]); return $s->fetch(); }
$h = loadH($db, $hid); if (!$h || $h['statut'] === 'demandee') redirect(APP_URL . '/modules/hospit/index.php');
$pid = (int)$h['patient_id']; $actif = in_array($h['statut'], ['en_cours', 'sortie_proposee'], true);
$s = $db->prepare('SELECT * FROM patients WHERE id=?'); $s->execute([$pid]); $p = $s->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) $err = 'Erreur de sécurité.';
    else try {
        $a = $_POST['action'] ?? '';
        if ($a === 'soin' && can('hospit.soigner') && $actif && trim($_POST['contenu']) !== '') {
            $t = in_array($_POST['type'], ['soin', 'traitement', 'visite_medecin', 'observation'], true) ? $_POST['type'] : 'soin';
            $db->prepare('INSERT INTO soins_hospit (hospit_id,type,contenu,auteur_id) VALUES (?,?,?,?)')->execute([$hid, $t, trim($_POST['contenu']), $user['id']]); $msg = 'Entrée ajoutée.';
        } elseif ($a === 'constantes' && can('constantes.saisir') && $actif) {
            $n = fn($k) => ($_POST[$k] ?? '') === '' ? null : $_POST[$k];
            $db->prepare('INSERT INTO constantes (patient_id,hospit_id,saisi_par,tension_sys,tension_dia,temperature,pouls,spo2,poids,glycemie,remarque) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
               ->execute([$pid, $hid, $user['id'], $n('sys'), $n('dia'), $n('temp'), $n('pouls'), $n('spo2'), $n('poids'), $n('glyc'), trim($_POST['remarque'] ?? '') ?: null]); $msg = 'Constantes enregistrées.';
        } elseif ($a === 'ordonnance' && can('consultation.faire') && $actif) {
            $meds = array_filter(array_map('trim', $_POST['med'] ?? []));
            if ($meds) { $db->prepare('INSERT INTO ordonnances (hospit_id,patient_id,medecin_id) VALUES (?,?,?)')->execute([$hid, $pid, $user['id']]); $oid = (int)$db->lastInsertId();
                $ins = $db->prepare('INSERT INTO ordonnance_lignes (ordonnance_id,medicament,posologie,duree) VALUES (?,?,?,?)');
                foreach ($_POST['med'] as $i => $m) if (trim($m) !== '') $ins->execute([$oid, trim($m), trim($_POST['poso'][$i] ?? ''), trim($_POST['duree'][$i] ?? '')]);
                auditLog('ORDONNANCE', $oid, 'ordonnances'); $msg = 'Ordonnance créée.'; }
        } elseif ($a === 'examen' && can('examens.prescrire') && $actif) {
            $ids = array_map('intval', $_POST['ex'] ?? []);
            if ($ids) { $lot = 'L' . date('ymdHis') . $pid; $fid = factureSejour($hid, $pid);
                foreach ($ids as $eid) { $e = $db->prepare('SELECT * FROM examens_catalogue WHERE id=? AND actif=1'); $e->execute([$eid]); if ($e = $e->fetch()) {
                    $db->prepare("INSERT INTO examens_prescrits (lot,patient_id,hospit_id,prescripteur_id,catalogue_id,libelle,prix,statut,facture_id) VALUES (?,?,?,?,?,?,?,'prescrit',?)")->execute([$lot, $pid, $hid, $user['id'], $eid, $e['libelle'], $e['prix'], $fid]);
                    ajouterLigneFacture($fid, 'Examen : ' . $e['libelle'], 1, (int)$e['prix']); } }
                auditLog('PRESCRIPTION_EXAMENS', $hid, 'hospitalisations'); $msg = 'Examens prescrits et ajoutés à la facture du séjour.'; }
        } elseif ($a === 'facturer_nuits' && can('caisse.gerer') && $actif) { majLigneChambre(loadH($db, $hid)); $msg = 'Nuitées mises à jour.';
        } elseif ($a === 'ligne' && can('caisse.gerer') && $actif && trim($_POST['libelle']) !== '') { ajouterLigneFacture(factureSejour($hid, $pid), trim($_POST['libelle']), max(1, (int)$_POST['qte']), max(0, (int)$_POST['pu'])); $msg = 'Ligne ajoutée à la facture.';
        } elseif ($a === 'paiement' && can('caisse.gerer')) {
            $reste = max(0, (int)$_POST['montant']); $m = 0; // réparti sur les factures ouvertes du séjour
            $ouv = $db->prepare("SELECT id FROM factures WHERE hospit_id=? AND statut IN ('impayee','partielle') ORDER BY id"); $ouv->execute([$hid]);
            foreach ($ouv->fetchAll(PDO::FETCH_COLUMN) as $fo) { if ($reste <= 0) break; $x = enregistrerPaiement((int)$fo, $reste, $_POST['mode'] ?? 'especes', trim($_POST['reference'] ?? '') ?: null); $reste -= $x; $m += $x; }
            $msg = $m ? 'Paiement de ' . money($m) . ' enregistré.' : 'Aucun montant à encaisser.';
        } elseif ($a === 'proposer' && can('hospit.sortie_proposer') && $h['statut'] === 'en_cours') {
            $ts = ['guerison', 'amelioration', 'transfert', 'contre_avis', 'deces']; $t = in_array($_POST['type_sortie'], $ts, true) ? $_POST['type_sortie'] : 'amelioration';
            $db->prepare("UPDATE hospitalisations SET statut='sortie_proposee', type_sortie=?, bilan_sortie=?, consignes=?, repos_jours=?, destination=?, sortie_proposee_par=? WHERE id=?")
               ->execute([$t, trim($_POST['bilan']), trim($_POST['consignes']), max(0, (int)$_POST['repos']), trim($_POST['destination']) ?: null, $user['id'], $hid]);
            auditLog('SORTIE_PROPOSEE', $hid, 'hospitalisations'); $msg = 'Sortie proposée : la secrétaire peut maintenant solder la caisse et valider.';
        } elseif ($a === 'annuler_proposition' && can('hospit.sortie_proposer') && $h['statut'] === 'sortie_proposee') {
            $db->prepare("UPDATE hospitalisations SET statut='en_cours' WHERE id=?")->execute([$hid]); $msg = 'Proposition annulée.';
        } elseif ($a === 'valider' && can('hospit.sortie_valider') && $h['statut'] === 'sortie_proposee') {
            $db->prepare('UPDATE hospitalisations SET date_sortie=NOW() WHERE id=?')->execute([$hid]); // pour compter les nuits
            majLigneChambre(loadH($db, $hid));
            $solde = hospitSolde($hid); $der = trim($_POST['derogation'] ?? '');
            if ($solde > 0 && $der === '') { $db->prepare('UPDATE hospitalisations SET date_sortie=NULL WHERE id=?')->execute([$hid]); majLigneChambre(loadH($db, $hid)); throw new RuntimeException('Solde restant dû : ' . money($solde) . '. Encaissez-le, ou indiquez un motif de dérogation.'); }
            $db->prepare("UPDATE hospitalisations SET statut='sortie_validee', derogation=?, sortie_validee_par=? WHERE id=?")->execute([$solde > 0 ? $der : null, $user['id'], $hid]);
            $hh = loadH($db, $hid);
            $db->prepare("INSERT INTO certificats (type,patient_id,hospit_id,constat,repos_jours,date_debut_repos,medecin_id) VALUES ('hospitalisation',?,?,?,?,?,?)")
               ->execute([$pid, $hid, 'Hospitalisation du ' . date('d/m/Y', strtotime($hh['date_entree'])) . ' au ' . date('d/m/Y', strtotime($hh['date_sortie'])), $hh['repos_jours'], date('Y-m-d', strtotime($hh['date_sortie'])), $hh['sortie_proposee_par']]);
            auditLog('SORTIE_VALIDEE', $hid, 'hospitalisations', ['solde' => $solde, 'derogation' => $der]);
            redirect(APP_URL . '/modules/documents/print.php?type=certificat_hospit&id=' . $hid);
        }
    } catch (Throwable $e) { $err = $e->getMessage(); }
    $h = loadH($db, $hid); $actif = in_array($h['statut'], ['en_cours', 'sortie_proposee'], true);
}
$soins = $db->prepare('SELECT s.*, u.nom_complet FROM soins_hospit s LEFT JOIN users u ON u.id=s.auteur_id WHERE hospit_id=? ORDER BY s.cree_le DESC'); $soins->execute([$hid]); $soins = $soins->fetchAll();
$cst = $db->prepare('SELECT * FROM constantes WHERE hospit_id=? ORDER BY cree_le DESC LIMIT 8'); $cst->execute([$hid]); $cst = $cst->fetchAll();
$fac = $db->prepare("SELECT * FROM factures WHERE hospit_id=? AND statut<>'annulee' ORDER BY id"); $fac->execute([$hid]); $fac = $fac->fetchAll();
$lignes = []; foreach ($fac as $f) { $l = $db->prepare('SELECT * FROM facture_lignes WHERE facture_id=?'); $l->execute([$f['id']]); $lignes[$f['id']] = $l->fetchAll(); }
$exs = $db->prepare('SELECT * FROM examens_prescrits WHERE hospit_id=? ORDER BY id DESC'); $exs->execute([$hid]); $exs = $exs->fetchAll();
$ords = $db->prepare('SELECT o.*, (SELECT GROUP_CONCAT(medicament SEPARATOR ", ") FROM ordonnance_lignes WHERE ordonnance_id=o.id) meds FROM ordonnances o WHERE hospit_id=? ORDER BY id DESC'); $ords->execute([$hid]); $ords = $ords->fetchAll();
$catEx = can('examens.prescrire') ? $db->query('SELECT * FROM examens_catalogue WHERE actif=1 ORDER BY categorie,libelle')->fetchAll() : [];
$medocs = $db->query('SELECT nom FROM medicaments WHERE actif=1 ORDER BY nom')->fetchAll(PDO::FETCH_COLUMN);
$solde = hospitSolde($hid); $nuits = $h['date_entree'] ? nuitsHospit($h['date_entree'], $h['date_sortie']) : 0;
$csrf = generateCsrfToken(); $pageTitle = 'Séjour — ' . $p['nom']; require_once INCLUDES_PATH . '/header.php';
$tl = ['soin' => ['Soin', 'info'], 'traitement' => ['Traitement', 'primary'], 'visite_medecin' => ['Visite médecin', 'success'], 'observation' => ['Observation', 'secondary']];
$tsortie = ['guerison' => 'Guérison', 'amelioration' => 'Amélioration', 'transfert' => 'Transfert', 'contre_avis' => 'Sortie contre avis médical', 'deces' => 'Décès'];
$P = APP_URL . '/modules/documents/print.php?id=' . $hid;
$hid_ = '<input type="hidden" name="csrf_token" value="' . $csrf . '">';
?>
<div class="d-flex align-items-center gap-2 mb-3 flex-wrap"><a href="index.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left"></i></a>
<h4 class="mb-0 fw-bold" style="color:var(--hc-blue-dark)"><i class="bi bi-hospital me-2"></i><?= sanitize($p['nom'] . ' ' . $p['prenom']) ?></h4>
<span class="badge bg-<?= $actif ? ($h['statut'] === 'en_cours' ? 'primary' : 'warning') : 'success' ?>"><?= ['en_cours' => 'Hospitalisé', 'sortie_proposee' => 'Sortie proposée', 'sortie_validee' => 'Sorti', 'annulee' => 'Annulé'][$h['statut']] ?></span>
<div class="ms-auto d-flex gap-1 flex-wrap"><a class="btn btn-sm btn-outline-primary" href="<?= APP_URL ?>/modules/dossier/fiche.php?id=<?= $pid ?>"><i class="bi bi-folder2-open me-1"></i>Dossier</a>
<?php if (can('documents.imprimer')): ?><a class="btn btn-sm btn-outline-secondary" target="_blank" href="<?= $P ?>&type=hospit_fiche"><i class="bi bi-printer me-1"></i>Fiche de séjour</a>
<?php if ($h['statut'] === 'sortie_validee'): ?><a class="btn btn-sm btn-success" target="_blank" href="<?= $P ?>&type=certificat_hospit"><i class="bi bi-file-earmark-medical me-1"></i>Certificat</a><a class="btn btn-sm btn-outline-secondary" target="_blank" href="<?= $P ?>&type=compte_rendu"><i class="bi bi-file-earmark-text me-1"></i>Compte rendu</a><?php endif; endif; ?></div></div>
<?php if (!empty($_GET['admis'])): ?><div class="alert alert-success py-2">Patient admis en chambre <?= sanitize($h['chambre']) ?>.</div><?php endif; ?>
<?php if ($msg): ?><div class="alert alert-success py-2"><?= sanitize($msg) ?></div><?php endif; ?><?php if ($err): ?><div class="alert alert-danger py-2"><?= sanitize($err) ?></div><?php endif; ?>
<div class="row g-3"><div class="col-lg-7">
 <div class="hc-card mb-3"><div class="row small"><div class="col-6 col-md-3"><span class="text-muted">Chambre</span><br><strong><?= sanitize($h['chambre'] ?? '—') ?></strong> lit <?= (int)$h['lit'] ?><br><?= sanitize($h['categorie'] ?? '') ?></div><div class="col-6 col-md-3"><span class="text-muted">Entrée</span><br><strong><?= date('d/m/Y H:i', strtotime($h['date_entree'])) ?></strong></div><div class="col-6 col-md-3"><span class="text-muted">Durée</span><br><strong><?= $nuits ?> nuit(s)</strong><?= $h['date_sortie'] ? '<br>Sortie ' . date('d/m/Y H:i', strtotime($h['date_sortie'])) : '' ?></div><div class="col-6 col-md-3"><span class="text-muted">Âge</span><br><strong><?= ageFromDob($p['date_naissance']) ?></strong></div></div>
 <hr class="my-2"><div class="small"><strong>Motif :</strong> <?= sanitize($h['motif'] ?? '—') ?><br><strong>Diagnostic d'entrée :</strong> <?= sanitize($h['diagnostic_entree'] ?? '—') ?></div></div>

 <?php if ($actif && can('hospit.soigner')): ?><div class="hc-card mb-3"><h6 class="fw-bold">Nouvelle entrée (soin, traitement, observation)</h6><form method="POST" class="row g-2"><?= $hid_ ?><input type="hidden" name="action" value="soin">
 <div class="col-md-3"><select class="form-select form-select-sm" name="type"><?php foreach ($tl as $k => [$l]): if ($k === 'visite_medecin' && !can('consultation.faire')) continue; ?><option value="<?= $k ?>"><?= $l ?></option><?php endforeach; ?></select></div><div class="col-md-7"><input class="form-control form-control-sm" name="contenu" placeholder="Ex. Perfusion SG5% posée, T° 38,2…" required></div><div class="col-md-2"><button class="btn btn-sm btn-hc-primary w-100">Ajouter</button></div></form></div><?php endif; ?>
 <?php if ($actif && can('constantes.saisir')): ?><div class="hc-card mb-3"><h6 class="fw-bold">Constantes</h6><form method="POST" class="row g-1"><?= $hid_ ?><input type="hidden" name="action" value="constantes">
 <?php foreach (['sys' => 'Sys', 'dia' => 'Dia', 'temp' => 'T°', 'pouls' => 'Pouls', 'spo2' => 'SpO₂', 'poids' => 'Poids', 'glyc' => 'Glyc.'] as $k => $l): ?><div class="col-4 col-md"><input class="form-control form-control-sm" name="<?= $k ?>" type="number" step="any" placeholder="<?= $l ?>"></div><?php endforeach; ?><div class="col-12 col-md-2"><button class="btn btn-sm btn-hc-primary w-100">Enregistrer</button></div></form>
 <?php if ($cst): ?><div class="table-responsive mt-2"><table class="table table-sm small mb-0"><tr><th>Date</th><th>TA</th><th>T°</th><th>Pouls</th><th>SpO₂</th></tr><?php foreach ($cst as $c): ?><tr><td><?= date('d/m H:i', strtotime($c['cree_le'])) ?></td><td><?= $c['tension_sys'] ? $c['tension_sys'] . '/' . $c['tension_dia'] : '—' ?></td><td><?= $c['temperature'] ?? '—' ?></td><td><?= $c['pouls'] ?? '—' ?></td><td><?= $c['spo2'] ?? '—' ?></td></tr><?php endforeach; ?></table></div><?php endif; ?></div><?php endif; ?>

 <div class="hc-card mb-3"><h6 class="fw-bold">Suivi du séjour</h6><?php foreach ($soins as $so): [$l, $c] = $tl[$so['type']]; ?><div class="border-bottom py-2 small"><span class="badge bg-<?= $c ?>"><?= $l ?></span> <?= sanitize($so['contenu']) ?><div class="text-muted"><?= date('d/m/Y H:i', strtotime($so['cree_le'])) ?> · <?= sanitize($so['nom_complet'] ?? '') ?></div></div><?php endforeach; if (!$soins) echo '<p class="text-muted small mb-0">Aucune entrée.</p>'; ?></div>

 <?php if ($ords || ($actif && can('consultation.faire'))): ?><div class="hc-card mb-3"><h6 class="fw-bold">Ordonnances</h6><?php foreach ($ords as $o): ?><div class="small border-bottom py-1"><?= date('d/m H:i', strtotime($o['cree_le'])) ?> — <?= sanitize($o['meds']) ?> <a class="ms-2" target="_blank" href="<?= APP_URL ?>/modules/documents/print.php?type=ordonnance&id=<?= $o['id'] ?>"><i class="bi bi-printer"></i></a></div><?php endforeach; ?>
 <?php if ($actif && can('consultation.faire')): ?><form method="POST" class="mt-2"><?= $hid_ ?><input type="hidden" name="action" value="ordonnance"><datalist id="meds"><?php foreach ($medocs as $m): ?><option value="<?= sanitize($m) ?>"><?php endforeach; ?></datalist><div id="ol"></div><button type="button" class="btn btn-sm btn-outline-primary" onclick="addL()">+ médicament</button> <button class="btn btn-sm btn-hc-primary">Créer l'ordonnance</button></form>
 <script>function addL(){var d=document.createElement('div');d.className='row g-1 mb-1';d.innerHTML='<div class="col-5"><input class="form-control form-control-sm" list="meds" name="med[]" placeholder="Médicament"></div><div class="col-4"><input class="form-control form-control-sm" name="poso[]" placeholder="Posologie"></div><div class="col-3"><input class="form-control form-control-sm" name="duree[]" placeholder="Durée"></div>';document.getElementById('ol').appendChild(d);}addL();</script><?php endif; ?></div><?php endif; ?>

 <?php if ($exs || ($actif && $catEx)): ?><div class="hc-card mb-3"><h6 class="fw-bold">Examens</h6><?php foreach ($exs as $e): ?><div class="small border-bottom py-1"><?= sanitize($e['libelle']) ?> <span class="badge bg-secondary"><?= $e['statut'] ?></span><?= $e['resultat'] ? ' — ' . sanitize($e['resultat']) : '' ?></div><?php endforeach; ?>
 <?php if ($actif && $catEx): ?><form method="POST" class="mt-2"><?= $hid_ ?><input type="hidden" name="action" value="examen"><div class="row g-1"><?php foreach ($catEx as $e): ?><div class="col-md-6"><label class="small"><input type="checkbox" name="ex[]" value="<?= $e['id'] ?>"> <?= sanitize($e['libelle']) ?> <span class="text-muted">(<?= money($e['prix']) ?>)</span></label></div><?php endforeach; ?></div><button class="btn btn-sm btn-hc-primary mt-2">Prescrire les examens cochés</button></form><?php endif; ?></div><?php endif; ?>
</div>

<div class="col-lg-5">
 <?php if (can('caisse.gerer') || $fac): ?><div class="hc-card mb-3"><div class="d-flex justify-content-between"><h6 class="fw-bold">Facturation du séjour</h6><?php foreach ($fac as $f): ?><a class="small" href="<?= APP_URL ?>/modules/caisse/facture.php?id=<?= $f['id'] ?>"><?= sanitize($f['numero']) ?></a><?php endforeach; ?></div>
 <table class="table table-sm small mb-1"><?php foreach ($lignes as $ls) foreach ($ls as $l): ?><tr><td><?= sanitize($l['libelle']) ?></td><td class="text-end"><?= $l['quantite'] ?> × <?= money($l['prix_unitaire']) ?></td></tr><?php endforeach; ?></table>
 <div class="d-flex justify-content-between"><span>Total</span><strong><?= money(array_sum(array_column($fac, 'total'))) ?></strong></div><div class="d-flex justify-content-between"><span>Payé</span><span><?= money(array_sum(array_column($fac, 'montant_paye'))) ?></span></div><div class="d-flex justify-content-between"><strong>Reste dû</strong><strong class="text-<?= $solde > 0 ? 'danger' : 'success' ?>"><?= money($solde) ?></strong></div>
 <?php if (can('caisse.gerer') && $actif): ?><hr class="my-2"><form method="POST" class="row g-1 mb-2"><?= $hid_ ?><input type="hidden" name="action" value="paiement"><div class="col-5"><input type="number" min="1" class="form-control form-control-sm" name="montant" value="<?= $solde ?>"></div><div class="col-4"><select class="form-select form-select-sm" name="mode"><option value="especes">Espèces</option><option value="orange_money">Orange M.</option><option value="mtn_momo">MoMo</option><option value="carte">Carte</option></select></div><div class="col-3"><button class="btn btn-sm btn-success w-100">Encaisser</button></div></form>
 <form method="POST" class="row g-1"><?= $hid_ ?><input type="hidden" name="action" value="ligne"><div class="col-12"><input class="form-control form-control-sm" name="libelle" placeholder="Autre frais (ex. Soins infirmiers)" required></div><div class="col-3"><input type="number" min="1" class="form-control form-control-sm" name="qte" value="1"></div><div class="col-5"><input type="number" min="0" class="form-control form-control-sm" name="pu" placeholder="PU"></div><div class="col-4"><button class="btn btn-sm btn-outline-primary w-100">Ajouter</button></div></form>
 <form method="POST" class="mt-2"><?= $hid_ ?><input type="hidden" name="action" value="facturer_nuits"><button class="btn btn-sm btn-outline-secondary w-100">Mettre à jour les nuitées</button></form><?php endif; ?>
 <?php if ($fac && can('documents.imprimer')): ?><a class="btn btn-sm btn-outline-secondary w-100 mt-2" target="_blank" href="<?= $P ?>&type=facture_sejour"><i class="bi bi-printer me-1"></i>Imprimer la facture du séjour</a><?php endif; ?></div><?php endif; ?>

 <div class="hc-card"><h6 class="fw-bold"><i class="bi bi-box-arrow-right me-1"></i>Sortie</h6>
 <?php if ($h['statut'] === 'en_cours'): if (can('hospit.sortie_proposer')): ?>
 <form method="POST"><?= $hid_ ?><input type="hidden" name="action" value="proposer"><label class="form-label small mb-0">Type de sortie</label><select class="form-select form-select-sm mb-2" name="type_sortie"><?php foreach ($tsortie as $k => $l): ?><option value="<?= $k ?>"><?= $l ?></option><?php endforeach; ?></select>
 <label class="form-label small mb-0">Bilan / évolution</label><textarea class="form-control form-control-sm mb-2" name="bilan" rows="3"></textarea><label class="form-label small mb-0">Consignes & traitement de sortie</label><textarea class="form-control form-control-sm mb-2" name="consignes" rows="2"></textarea>
 <div class="row g-1 mb-2"><div class="col-5"><label class="form-label small mb-0">Repos (jours)</label><input type="number" min="0" class="form-control form-control-sm" name="repos" value="0"></div><div class="col-7"><label class="form-label small mb-0">Destination (transfert)</label><input class="form-control form-control-sm" name="destination"></div></div><button class="btn btn-warning btn-sm w-100">Proposer la sortie</button></form>
 <?php else: ?><p class="small text-muted mb-0">La sortie doit être proposée par un médecin.</p><?php endif;
 elseif ($h['statut'] === 'sortie_proposee'): ?>
 <div class="small mb-2"><span class="badge bg-warning text-dark"><?= $tsortie[$h['type_sortie']] ?></span> Repos : <strong><?= (int)$h['repos_jours'] ?> j</strong><br><?= nl2br(sanitize($h['bilan_sortie'] ?? '')) ?></div>
 <?php if (can('hospit.sortie_valider')): ?><form method="POST" onsubmit="return confirm('Valider la sortie et émettre le certificat ?')"><?= $hid_ ?><input type="hidden" name="action" value="valider">
 <?php if ($solde > 0): ?><div class="alert alert-danger py-1 small">Reste dû : <?= money($solde) ?>. Encaissez avant la sortie, ou saisissez un motif de dérogation.</div><input class="form-control form-control-sm mb-2" name="derogation" placeholder="Motif de dérogation (facultatif si soldé)"><?php else: ?><div class="alert alert-success py-1 small mb-2">Caisse soldée ✔</div><?php endif; ?>
 <button class="btn btn-success btn-sm w-100">Valider la sortie + certificat</button></form><?php endif; ?>
 <?php if (can('hospit.sortie_proposer')): ?><form method="POST" class="mt-2"><?= $hid_ ?><input type="hidden" name="action" value="annuler_proposition"><button class="btn btn-sm btn-outline-secondary w-100">Annuler la proposition</button></form><?php endif;
 else: ?><div class="small"><span class="badge bg-success"><?= $tsortie[$h['type_sortie']] ?? '' ?></span> le <?= date('d/m/Y H:i', strtotime($h['date_sortie'])) ?> · repos <?= (int)$h['repos_jours'] ?> j<?= $h['derogation'] ? '<br><span class="text-danger">Dérogation : ' . sanitize($h['derogation']) . '</span>' : '' ?></div><?php endif; ?></div>
</div></div>
<?php require_once INCLUDES_PATH . '/footer.php'; ?>
