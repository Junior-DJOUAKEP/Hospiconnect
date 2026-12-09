<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
requireAuth();requirePerm('rdv.gerer');
requireModule('rdv');
$user = currentUser(); $db = getDB(); $role = $user['role'];
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    $a = $_POST['action'] ?? '';
    if ($a === 'creer') {
        $pid = (int)$_POST['patient_id']; $sid = (int)$_POST['service_id']; $d = str_replace('T', ' ', $_POST['date_rdv'] ?? '');
        if ($pid && $sid && strtotime($d)) {
            $db->prepare("INSERT INTO rendez_vous (patient_id,service_id,medecin_id,date_rdv,motif,statut,cree_par) VALUES (?,?,?,?,?,'confirme',?)")
               ->execute([$pid, $sid, ($_POST['medecin_id'] ?? '') ?: null, $d, trim($_POST['motif'] ?? '') ?: null, $user['id']]);
            $p = $db->prepare('SELECT prenom, telephone FROM patients WHERE id=?'); $p->execute([$pid]); $p = $p->fetch();
            if ($p['telephone']) sendSms($p['telephone'], APP_ETABLISSEMENT . ": {$p['prenom']}, rendez-vous confirmé le " . date('d/m/Y à H:i', strtotime($d)) . '.', $pid, 0, 'rdv');
            auditLog('CREATION_RDV', (int)$db->lastInsertId(), 'rendez_vous');
            $msg = 'Rendez-vous enregistré.';
        } else $msg = 'Patient, service et date sont obligatoires.';
    } elseif ($a === 'statut' && in_array($_POST['statut'] ?? '', ['prevu','confirme','venu','annule','manque'])) {
        $db->prepare('UPDATE rendez_vous SET statut=? WHERE id=?')->execute([$_POST['statut'], (int)$_POST['id']]);
        auditLog('STATUT_RDV', (int)$_POST['id'], 'rendez_vous', ['statut' => $_POST['statut']]);
    } elseif ($a === 'rappel') {
        $r = $db->prepare('SELECT r.date_rdv, p.prenom, p.telephone, p.id pid FROM rendez_vous r JOIN patients p ON p.id=r.patient_id WHERE r.id=?'); $r->execute([(int)$_POST['id']]); $r = $r->fetch();
        if ($r && $r['telephone']) { sendSms($r['telephone'], APP_ETABLISSEMENT . ": rappel {$r['prenom']}, rendez-vous le " . date('d/m/Y à H:i', strtotime($r['date_rdv'])) . '.', (int)$r['pid'], 0, 'rdv'); $msg = 'Rappel envoyé.'; }
    }
}
$filtre = $_GET['f'] ?? 'avenir';
$where = match ($filtre) { 'jour' => 'DATE(r.date_rdv)=CURDATE()', 'demandes' => "r.statut='demande'", 'tous' => '1=1', default => "r.date_rdv >= CURDATE() AND r.statut IN ('demande','prevu','confirme')" };
$params = [];
if (in_array($role, ['medecin','medecin_chef'])) { $where .= ' AND (r.medecin_id=? OR r.medecin_id IS NULL)'; $params[] = $user['id']; }
$st = $db->prepare("SELECT r.*, COALESCE(CONCAT(p.nom,' ',p.prenom), r.nom_demande) nom, COALESCE(p.telephone, r.tel_demande) tel, s.nom_service, u.nom_complet medecin
   FROM rendez_vous r LEFT JOIN patients p ON p.id=r.patient_id LEFT JOIN services s ON s.id=r.service_id LEFT JOIN users u ON u.id=r.medecin_id
   WHERE $where ORDER BY r.date_rdv ASC LIMIT 200");
$st->execute($params); $rdvs = $st->fetchAll();
$nbDemandes = (int)$db->query("SELECT COUNT(*) FROM rendez_vous WHERE statut='demande'")->fetchColumn();
$services = $db->query('SELECT id, nom_service FROM services WHERE actif=1 ORDER BY nom_service')->fetchAll();
$medecins = $db->query("SELECT id, nom_complet FROM users WHERE role IN ('medecin','medecin_chef') AND actif=1 ORDER BY nom_complet")->fetchAll();
$patients = $db->query('SELECT id, nom, prenom, ipp FROM patients ORDER BY nom, prenom LIMIT 500')->fetchAll();
$preP = (int)($_GET['patient_id'] ?? 0);
$csrf = generateCsrfToken();
$pageTitle = 'Rendez-vous';
require_once INCLUDES_PATH . '/header.php';
$lbl = ['demande'=>['Demande en ligne','info'],'prevu'=>['Prévu','secondary'],'confirme'=>['Confirmé','primary'],'venu'=>['Venu','success'],'annule'=>['Annulé','dark'],'manque'=>['Manqué','danger']];
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
  <h4 class="mb-0 fw-bold" style="color:var(--hc-blue-dark)"><i class="bi bi-calendar-check me-2"></i>Rendez-vous</h4>
  <div class="d-flex gap-2 flex-wrap"><?php foreach (['avenir'=>'À venir','jour'=>"Aujourd'hui",'demandes'=>'Demandes en ligne' . ($nbDemandes ? " ($nbDemandes)" : ''),'tous'=>'Tous'] as $k => $l): ?>
    <a class="btn btn-sm btn-<?= $filtre === $k ? 'primary' : 'outline-primary' ?>" href="?f=<?= $k ?>"><?= $l ?></a><?php endforeach; ?></div>
</div>
<?php if ($msg): ?><div class="alert alert-info py-2"><?= sanitize($msg) ?></div><?php endif; ?>
<div class="row g-3">
  <div class="col-lg-4"><div class="hc-card"><div class="hc-card-header"><div class="icon"><i class="bi bi-calendar-plus"></i></div><h5>Nouveau rendez-vous</h5></div>
    <form method="POST"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="creer">
      <label class="form-label small">Patient</label><select class="form-select form-select-sm mb-2" name="patient_id" required><option value="">— Choisir —</option><?php foreach ($patients as $p): ?><option value="<?= $p['id'] ?>" <?= $preP === (int)$p['id'] ? 'selected' : '' ?>><?= sanitize($p['nom'] . ' ' . $p['prenom'] . ' (' . $p['ipp'] . ')') ?></option><?php endforeach; ?></select>
      <label class="form-label small">Service</label><select class="form-select form-select-sm mb-2" name="service_id" required><?php foreach ($services as $s): ?><option value="<?= $s['id'] ?>" <?= $user['service_id'] == $s['id'] ? 'selected' : '' ?>><?= sanitize($s['nom_service']) ?></option><?php endforeach; ?></select>
      <label class="form-label small">Médecin (optionnel)</label><select class="form-select form-select-sm mb-2" name="medecin_id"><option value="">—</option><?php foreach ($medecins as $m): ?><option value="<?= $m['id'] ?>" <?= $role === 'medecin' && $m['id'] == $user['id'] ? 'selected' : '' ?>><?= sanitize($m['nom_complet']) ?></option><?php endforeach; ?></select>
      <label class="form-label small">Date et heure</label><input type="datetime-local" class="form-control form-control-sm mb-2" name="date_rdv" required>
      <input class="form-control form-control-sm mb-3" name="motif" placeholder="Motif">
      <button class="btn btn-hc-primary btn-sm w-100">Enregistrer (SMS de confirmation)</button></form>
    <div class="form-text mt-2">Lien de prise de RDV en ligne pour les patients : <a href="<?= APP_URL ?>/rdv_en_ligne.php" target="_blank">rdv_en_ligne.php</a></div></div></div>
  <div class="col-lg-8"><div class="hc-card"><div class="table-responsive"><table class="table table-hc table-hover mb-0 align-middle"><thead><tr><th>Date</th><th>Patient</th><th>Service / Médecin</th><th>Statut</th><th></th></tr></thead><tbody>
  <?php foreach ($rdvs as $r): [$sl, $sc] = $lbl[$r['statut']]; ?><tr>
    <td class="fw-semibold"><?= date('d/m/Y H:i', strtotime($r['date_rdv'])) ?></td>
    <td><?= sanitize($r['nom'] ?? '—') ?><br><small class="text-muted"><?= sanitize($r['tel'] ?? '') ?> <?= sanitize($r['motif'] ?? '') ?></small></td>
    <td><small><?= sanitize($r['nom_service'] ?? '') ?><br><?= sanitize($r['medecin'] ?? '') ?></small></td>
    <td><span class="badge bg-<?= $sc ?>"><?= $sl ?></span></td>
    <td><form method="POST" class="d-flex gap-1 flex-wrap"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="id" value="<?= $r['id'] ?>">
      <?php if (in_array($r['statut'], ['demande','prevu'])): ?><button name="action" value="statut" class="btn btn-sm btn-primary" onclick="this.form.insertAdjacentHTML('beforeend','<input type=hidden name=statut value=confirme>')">Confirmer</button><?php endif; ?>
      <?php if ($r['statut'] === 'confirme' && $r['tel'] && $r['patient_id']): ?><button name="action" value="rappel" class="btn btn-sm btn-outline-secondary" title="Envoyer un SMS de rappel"><i class="bi bi-chat-dots"></i></button><?php endif; ?>
      <?php if ($r['patient_id'] && can('accueil.gerer') && in_array($r['statut'], ['prevu','confirme'])): ?><a class="btn btn-sm btn-success" href="<?= APP_URL ?>/modules/secretariat/patient_new.php?patient_id=<?= $r['patient_id'] ?>" title="Patient arrivé → ticket">Arrivé</a><?php endif; ?>
      <?php if (!in_array($r['statut'], ['annule','venu','manque'])): ?><select name="statut" class="form-select form-select-sm" style="width:auto" onchange="this.form.insertAdjacentHTML('beforeend','<input type=hidden name=action value=statut>');this.form.submit()"><option value="">…</option><option value="venu">Venu</option><option value="manque">Manqué</option><option value="annule">Annuler</option></select><?php endif; ?></form></td>
  </tr><?php endforeach; if (!$rdvs): ?><tr><td colspan="5" class="text-center text-muted py-4">Aucun rendez-vous</td></tr><?php endif; ?></tbody></table></div></div></div>
</div>
<?php require_once INCLUDES_PATH . '/footer.php'; ?>
