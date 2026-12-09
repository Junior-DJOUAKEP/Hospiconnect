<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';

requireAuth();requirePerm('consultation.faire');
$user = currentUser();
$db   = getDB();

$ticketId = (int)($_GET['ticket_id'] ?? 0);
$st = $db->prepare('SELECT t.*, s.nom_service FROM tickets t JOIN services s ON s.id=t.service_id WHERE t.id=?');
$st->execute([$ticketId]);
$t = $st->fetch();
if (!$t) redirect(APP_URL . '/modules/medecin/dashboard.php');
$pid = (int)$t['patient_id'];
$st = $db->prepare('SELECT * FROM patients WHERE id=?'); $st->execute([$pid]); $p = $st->fetch();

// Consultation existante pour ce ticket ? (modification possible)
$st = $db->prepare('SELECT * FROM consultations WHERE ticket_id=? ORDER BY id DESC LIMIT 1'); $st->execute([$ticketId]);
$c = $st->fetch() ?: ['motif'=>$t['motif_visite'],'anamnese'=>'','examen_clinique'=>'','diagnostic'=>'','conduite'=>'','id'=>0];

$tarifs = $db->prepare('SELECT * FROM tarifs WHERE actif=1 AND (service_id IS NULL OR service_id=?) ORDER BY libelle');
$tarifs->execute([$t['service_id']]); $tarifs = $tarifs->fetchAll();
$medicaments = $db->query('SELECT nom FROM medicaments WHERE actif=1 ORDER BY nom')->fetchAll(PDO::FETCH_COLUMN);

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) { $error = 'Erreur de sécurité.'; }
    else {
        try {
            $db->beginTransaction();
            $vals = [trim($_POST['motif'] ?? ''), trim($_POST['anamnese'] ?? ''), trim($_POST['examen_clinique'] ?? ''), trim($_POST['diagnostic'] ?? ''), trim($_POST['conduite'] ?? '')];
            if ($c['id']) {
                $db->prepare('UPDATE consultations SET motif=?,anamnese=?,examen_clinique=?,diagnostic=?,conduite=? WHERE id=?')->execute([...$vals, $c['id']]);
                $cid = (int)$c['id'];
            } else {
                $db->prepare('INSERT INTO consultations (patient_id,ticket_id,medecin_id,service_id,motif,anamnese,examen_clinique,diagnostic,conduite) VALUES (?,?,?,?,?,?,?,?,?)')
                   ->execute([$pid, $ticketId, $user['id'], $t['service_id'], ...$vals]);
                $cid = (int)$db->lastInsertId();
            }
            auditLog('CONSULTATION', $cid, 'consultations', ['ticket' => $ticketId]);

            // Ordonnance
            $meds = array_filter(array_map('trim', $_POST['med'] ?? []));
            if ($meds) {
                $db->prepare('INSERT INTO ordonnances (consultation_id,patient_id,medecin_id) VALUES (?,?,?)')->execute([$cid, $pid, $user['id']]);
                $oid = (int)$db->lastInsertId();
                $ins = $db->prepare('INSERT INTO ordonnance_lignes (ordonnance_id,medicament,posologie,duree) VALUES (?,?,?,?)');
                foreach ($_POST['med'] as $i => $m) if (trim($m) !== '') $ins->execute([$oid, trim($m), trim($_POST['poso'][$i] ?? ''), trim($_POST['duree'][$i] ?? '')]);
                auditLog('ORDONNANCE', $oid, 'ordonnances');
            }

            // Facturation des actes cochés
            if (moduleActif('facturation') && !empty($_POST['actes'])) {
                $lignes = [];
                foreach ($tarifs as $tr) if (in_array($tr['id'], array_map('intval', $_POST['actes']))) $lignes[] = [$tr['libelle'], 1, $tr['prix']];
                if ($lignes) creerFacture($pid, $lignes, $ticketId, (int)$t['service_id'], (int)$user['id']);
            }

            // Examens prescrits (à payer à la caisse avant prélèvement)
            if (moduleActif('examens') && can('examens.prescrire') && !empty($_POST['exam'])) {
                $ids = array_map('intval', $_POST['exam']); $lig = []; $sel = [];
                foreach ($db->query('SELECT * FROM examens_catalogue WHERE actif=1')->fetchAll() as $ec) if (in_array((int)$ec['id'], $ids, true)) { $sel[] = $ec; $lig[] = ['Examen : ' . $ec['libelle'], 1, (int)$ec['prix']]; }
                if ($sel) {
                    $fidEx = creerFacture($pid, $lig, $ticketId, (int)$t['service_id'], (int)$user['id']); $lot = 'L' . date('ymdHis') . $pid;
                    $ie = $db->prepare("INSERT INTO examens_prescrits (lot,patient_id,consultation_id,prescripteur_id,catalogue_id,libelle,prix,statut,facture_id) VALUES (?,?,?,?,?,?,?,'prescrit',?)");
                    foreach ($sel as $ec) $ie->execute([$lot, $pid, $cid, $user['id'], $ec['id'], $ec['libelle'], $ec['prix'], $fidEx]);
                    auditLog('PRESCRIPTION_EXAMENS', $cid, 'consultations', ['n' => count($sel)]);
                }
            }
            // Décision d'hospitalisation (la secrétaire attribue la chambre)
            if (moduleActif('hospitalisation') && !empty($_POST['hospit'])) {
                $dj = $db->prepare("SELECT id FROM hospitalisations WHERE patient_id=? AND statut IN ('demandee','en_cours','sortie_proposee')"); $dj->execute([$pid]);
                if (!$dj->fetchColumn()) {
                    $db->prepare("INSERT INTO hospitalisations (patient_id,consultation_id,medecin_id,motif,diagnostic_entree,statut) VALUES (?,?,?,?,?,'demandee')")
                       ->execute([$pid, $cid, $user['id'], trim($_POST['hospit_motif'] ?? '') ?: $vals[0], $vals[3]]);
                    auditLog('DEMANDE_HOSPITALISATION', (int)$db->lastInsertId(), 'hospitalisations');
                }
            }
            // Certificat médical (signé par le médecin)
            if (can('certificat.valider') && !empty($_POST['certif'])) {
                $db->prepare("INSERT INTO certificats (type,patient_id,consultation_id,constat,repos_jours,date_debut_repos,medecin_id) VALUES ('consultation',?,?,?,?,CURDATE(),?)")
                   ->execute([$pid, $cid, trim($_POST['certif_constat'] ?? '') ?: ($vals[3] ?: null), max(0, (int)($_POST['certif_repos'] ?? 0)), $user['id']]);
                auditLog('CERTIFICAT', (int)$db->lastInsertId(), 'certificats');
            }

            // Prochain rendez-vous
            if (moduleActif('rdv') && !empty($_POST['rdv_date'])) {
                $db->prepare("INSERT INTO rendez_vous (patient_id,service_id,medecin_id,date_rdv,motif,statut,cree_par) VALUES (?,?,?,?,?,'prevu',?)")
                   ->execute([$pid, $t['service_id'], $user['id'], str_replace('T', ' ', $_POST['rdv_date']), 'Contrôle / suivi', $user['id']]);
            }

            // Clôture éventuelle
            if (!empty($_POST['cloturer'])) {
                $db->prepare("UPDATE tickets SET statut_ticket='termine', termine_le=NOW() WHERE id=? AND statut_ticket<>'termine'")->execute([$ticketId]);
                auditLog('TICKET_TERMINE', $ticketId, 'tickets');
            }
            $db->commit();
            redirect(APP_URL . '/modules/medecin/dashboard.php?saved=1');
        } catch (\Throwable $e) { $db->rollBack(); $error = 'Erreur : ' . $e->getMessage(); }
    }
}

$allergies = $db->prepare("SELECT * FROM antecedents WHERE patient_id=? AND actif=1 ORDER BY type='allergie' DESC, cree_le DESC"); $allergies->execute([$pid]); $antes = $allergies->fetchAll();
$v = $db->prepare('SELECT * FROM constantes WHERE patient_id=? ORDER BY cree_le DESC LIMIT 1'); $v->execute([$pid]); $v = $v->fetch();
$prev = $db->prepare('SELECT c.*, u.nom_complet medecin FROM consultations c LEFT JOIN users u ON u.id=c.medecin_id WHERE c.patient_id=? AND c.ticket_id<>? ORDER BY c.cree_le DESC LIMIT 3'); $prev->execute([$pid, $ticketId]); $prev = $prev->fetchAll();

$csrf = generateCsrfToken();
$pageTitle = 'Consultation ' . $t['numero_ticket'];
require_once INCLUDES_PATH . '/header.php';
?>
<div class="d-flex align-items-center gap-2 mb-3 flex-wrap">
  <a href="<?= APP_URL ?>/modules/medecin/dashboard.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left"></i></a>
  <h4 class="mb-0 fw-bold" style="color:var(--hc-blue-dark)"><i class="bi bi-journal-medical me-2"></i>Consultation — <?= sanitize($t['numero_ticket']) ?></h4>
  <a class="btn btn-sm btn-outline-primary ms-auto" target="_blank" href="<?= APP_URL ?>/modules/dossier/fiche.php?id=<?= $pid ?>"><i class="bi bi-folder2-open me-1"></i>Dossier complet</a>
</div>
<?php if ($error): ?><div class="alert alert-danger"><?= sanitize($error) ?></div><?php endif; ?>

<div class="row g-3">
  <div class="col-lg-4">
    <div class="hc-card mb-3">
      <h5 class="fw-bold mb-0"><?= sanitize($p['nom']) ?> <?= sanitize($p['prenom']) ?></h5>
      <div class="text-muted small"><?= $p['sexe']==='F'?'Femme':($p['sexe']==='M'?'Homme':'') ?> · <?= ageFromDob($p['date_naissance']) ?> · IPP <?= sanitize($p['ipp']) ?><?= $p['groupe_sanguin'] ? ' · ' . sanitize($p['groupe_sanguin']) : '' ?></div>
      <div class="small mt-1"><?= priorityBadge($t['niveau_priorite']) ?> <?= sanitize($t['motif_visite'] ?? '') ?></div>
    </div>
    <?php $al = array_filter($antes, fn($x) => $x['type']==='allergie'); if ($al): ?>
    <div class="alert alert-danger py-2 small"><i class="bi bi-exclamation-triangle-fill me-1"></i><strong>Allergies :</strong>
      <?php foreach ($al as $a): ?><span class="badge bg-danger"><?= sanitize($a['libelle']) ?></span> <?php endforeach; ?></div>
    <?php endif; ?>
    <div class="hc-card mb-3"><div class="hc-card-header"><div class="icon"><i class="bi bi-thermometer-half"></i></div><h5>Constantes</h5></div>
      <?php if ($v): ?><div class="small">
        Tension <strong><?= $v['tension_sys'] ? $v['tension_sys'].'/'.$v['tension_dia'] : '—' ?></strong> · T° <strong><?= $v['temperature'] ?? '—' ?></strong> · Pouls <strong><?= $v['pouls'] ?? '—' ?></strong> · SpO₂ <strong><?= $v['spo2'] ?? '—' ?></strong> · Poids <strong><?= $v['poids'] ?? '—' ?></strong>
        <div class="text-muted"><?= date('d/m/Y H:i', strtotime($v['cree_le'])) ?></div></div>
      <?php else: ?><p class="text-muted small mb-0">Aucune prise de constantes.</p><?php endif; ?></div>
    <div class="hc-card mb-3"><div class="hc-card-header"><div class="icon"><i class="bi bi-clipboard2-heart"></i></div><h5>Antécédents</h5></div>
      <?php foreach ($antes as $a): if ($a['type']==='allergie') continue; ?><div class="small border-bottom py-1"><strong><?= sanitize($a['libelle']) ?></strong> <span class="text-muted">(<?= sanitize($a['type']) ?>)</span></div><?php endforeach; ?>
      <?php if (!count(array_filter($antes, fn($x)=>$x['type']!=='allergie'))): ?><p class="text-muted small mb-0">Aucun.</p><?php endif; ?>
      <a class="small" target="_blank" href="<?= APP_URL ?>/modules/dossier/fiche.php?id=<?= $pid ?>&tab=antecedents">+ Compléter les antécédents</a></div>
    <?php if ($prev): ?><div class="hc-card"><div class="hc-card-header"><div class="icon"><i class="bi bi-clock-history"></i></div><h5>Visites précédentes</h5></div>
      <?php foreach ($prev as $pv): ?><div class="small border-bottom py-2"><strong><?= date('d/m/Y', strtotime($pv['cree_le'])) ?></strong> — <?= sanitize($pv['motif'] ?? '') ?><div class="text-muted">Dg : <?= sanitize(mb_strimwidth($pv['diagnostic'] ?? '—', 0, 90, '…')) ?></div></div><?php endforeach; ?></div><?php endif; ?>
  </div>

  <div class="col-lg-8">
    <form method="POST" class="hc-card">
      <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
      <div class="row g-3">
        <div class="col-12"><label class="form-label">Motif</label><input class="form-control" name="motif" value="<?= sanitize($c['motif'] ?? '') ?>"></div>
        <div class="col-12"><label class="form-label">Anamnèse / plaintes</label><textarea class="form-control" name="anamnese" rows="3"><?= sanitize($c['anamnese'] ?? '') ?></textarea></div>
        <div class="col-12"><label class="form-label">Examen clinique</label><textarea class="form-control" name="examen_clinique" rows="3"><?= sanitize($c['examen_clinique'] ?? '') ?></textarea></div>
        <div class="col-md-6"><label class="form-label">Diagnostic</label><textarea class="form-control" name="diagnostic" rows="3"><?= sanitize($c['diagnostic'] ?? '') ?></textarea></div>
        <div class="col-md-6"><label class="form-label">Conduite à tenir</label><textarea class="form-control" name="conduite" rows="3"><?= sanitize($c['conduite'] ?? '') ?></textarea></div>

        <div class="col-12"><hr><h6><i class="bi bi-capsule me-1"></i>Ordonnance <small class="text-muted">(laisser vide s'il n'y en a pas)</small></h6>
          <datalist id="meds"><?php foreach ($medicaments as $m): ?><option value="<?= sanitize($m) ?>"><?php endforeach; ?></datalist>
          <div id="ordo-lines"></div>
          <button type="button" class="btn btn-sm btn-outline-primary" onclick="addLine()"><i class="bi bi-plus"></i> Ajouter un médicament</button></div>

        <?php if (moduleActif('facturation') && $tarifs): ?>
        <div class="col-12"><hr><h6><i class="bi bi-receipt me-1"></i>Actes à facturer</h6>
          <div class="row g-1"><?php foreach ($tarifs as $tr): ?>
            <div class="col-md-6"><label class="form-check border rounded p-2 ps-4 d-block small"><input class="form-check-input" type="checkbox" name="actes[]" value="<?= $tr['id'] ?>"> <?= sanitize($tr['libelle']) ?> <span class="float-end fw-bold"><?= money($tr['prix']) ?></span></label></div>
          <?php endforeach; ?></div></div>
        <?php endif; ?>

        <?php if (moduleActif('examens') && can('examens.prescrire')): $catEx = $db->query('SELECT * FROM examens_catalogue WHERE actif=1 ORDER BY categorie,libelle')->fetchAll(); if ($catEx): ?>
        <div class="col-12"><hr><h6><i class="bi bi-eyedropper me-1"></i>Examens à prescrire <small class="text-muted">(facturés à la caisse avant prélèvement)</small></h6>
          <div class="row g-1"><?php foreach ($catEx as $ex): ?><div class="col-md-6"><label class="form-check border rounded p-2 ps-4 d-block small"><input class="form-check-input" type="checkbox" name="exam[]" value="<?= $ex['id'] ?>"> <?= sanitize($ex['libelle']) ?> <span class="float-end fw-bold"><?= money($ex['prix']) ?></span></label></div><?php endforeach; ?></div></div>
        <?php endif; endif; ?>

        <?php if (moduleActif('hospitalisation')): ?>
        <div class="col-12"><hr><div class="form-check"><input class="form-check-input" type="checkbox" name="hospit" id="hosp" value="1" onchange="document.getElementById('hmot').classList.toggle('d-none',!this.checked)"><label class="form-check-label fw-semibold" for="hosp"><i class="bi bi-hospital me-1"></i>Hospitalisation nécessaire</label></div>
          <input class="form-control mt-2 d-none" id="hmot" name="hospit_motif" placeholder="Motif de l'hospitalisation (la secrétaire attribuera la chambre)"></div>
        <?php endif; ?>

        <?php if (can('certificat.valider')): ?>
        <div class="col-12"><hr><div class="form-check"><input class="form-check-input" type="checkbox" name="certif" id="cert" value="1" onchange="document.getElementById('cbox').classList.toggle('d-none',!this.checked)"><label class="form-check-label fw-semibold" for="cert"><i class="bi bi-file-earmark-medical me-1"></i>Délivrer un certificat médical</label>
          <?php if ($c['id']): foreach ($db->query('SELECT id FROM certificats WHERE consultation_id=' . (int)$c['id'])->fetchAll() as $ce): ?> <a class="small ms-2" target="_blank" href="<?= APP_URL ?>/modules/documents/print.php?type=certificat&id=<?= $ce['id'] ?>">imprimer certificat n°<?= $ce['id'] ?></a><?php endforeach; endif; ?></div>
          <div id="cbox" class="row g-2 mt-1 d-none"><div class="col-md-8"><input class="form-control" name="certif_constat" placeholder="Constat (par défaut : le diagnostic)"></div><div class="col-md-4"><input type="number" min="0" class="form-control" name="certif_repos" value="0" placeholder="Jours de repos"></div></div></div>
        <?php endif; ?>

        <?php if (moduleActif('rdv')): ?>
        <div class="col-md-6"><label class="form-label"><i class="bi bi-calendar-plus me-1"></i>Prochain rendez-vous (optionnel)</label><input type="datetime-local" class="form-control" name="rdv_date"></div>
        <?php endif; ?>

        <div class="col-12 d-flex gap-2 flex-wrap">
          <button class="btn btn-outline-primary" type="submit"><i class="bi bi-save me-1"></i>Enregistrer</button>
          <button class="btn btn-success" type="submit" name="cloturer" value="1"><i class="bi bi-check2-circle me-1"></i>Enregistrer et clôturer la visite</button>
        </div>
      </div>
    </form>
  </div>
</div>
<script>
function addLine(){
  var d=document.createElement('div'); d.className='row g-2 mb-2';
  d.innerHTML='<div class="col-md-5"><input class="form-control form-control-sm" list="meds" name="med[]" placeholder="Médicament"></div>'+
   '<div class="col-md-4"><input class="form-control form-control-sm" name="poso[]" placeholder="Posologie (ex : 1 cp x 3/j)"></div>'+
   '<div class="col-md-3"><input class="form-control form-control-sm" name="duree[]" placeholder="Durée (5 jours)"></div>';
  document.getElementById('ordo-lines').appendChild(d);
}
addLine();
</script>
<?php require_once INCLUDES_PATH . '/footer.php'; ?>
