<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';

requireAuth(); requirePerm('dossier.voir');
$user = currentUser();
$db   = getDB();
$role = $user['role'];

$id = (int)($_GET['id'] ?? 0);
$st = $db->prepare('SELECT * FROM patients WHERE id=?');
$st->execute([$id]);
$p = $st->fetch();
if (!$p) { redirect(APP_URL . '/modules/secretariat/patient_search.php'); }

$tab = $_GET['tab'] ?? 'resume';
$msg = '';
$canEditId   = can('patients.modifier');
$canVitals   = can('constantes.saisir');
$canAnte     = can('dossier.completer');

// ─── Traitement des formulaires ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $msg = 'danger|Erreur de sécurité, rechargez la page.';
    } else {
        $a = $_POST['action'] ?? '';

        if ($a === 'identite' && $canEditId) {
            $db->prepare('UPDATE patients SET nom=?,prenom=?,sexe=?,date_naissance=?,telephone=?,email=?,adresse=?,profession=?,groupe_sanguin=?,urgence_nom=?,urgence_tel=? WHERE id=?')
               ->execute([trim($_POST['nom']), trim($_POST['prenom']), ($_POST['sexe'] ?? '') ?: null, $_POST['date_naissance'],
                          trim($_POST['telephone']) ?: null, trim($_POST['email']) ?: null, trim($_POST['adresse']) ?: null,
                          trim($_POST['profession']) ?: null, trim($_POST['groupe_sanguin']) ?: null,
                          trim($_POST['urgence_nom']) ?: null, trim($_POST['urgence_tel']) ?: null, $id]);
            auditLog('MODIF_PATIENT', $id, 'patients');
            $msg = 'success|Identité mise à jour.'; $tab = 'resume';
        }
        elseif ($a === 'antecedent' && $canAnte) {
            $lib = trim($_POST['libelle'] ?? '');
            if ($lib !== '') {
                $type = $_POST['type'] ?? 'medical';
                $db->prepare('INSERT INTO antecedents (patient_id,type,libelle,details,gravite,date_debut,ajoute_par) VALUES (?,?,?,?,?,?,?)')
                   ->execute([$id, $type, $lib, trim($_POST['details'] ?? '') ?: null,
                              $type === 'allergie' ? (($_POST['gravite'] ?? '') ?: null) : null,
                              trim($_POST['date_debut'] ?? '') ?: null, $user['id']]);
                auditLog('AJOUT_ANTECEDENT', $id, 'antecedents', ['type' => $type]);
                $msg = 'success|Antécédent ajouté au dossier.';
            }
            $tab = 'antecedents';
        }
        elseif ($a === 'antecedent_toggle' && $canAnte) {
            $db->prepare('UPDATE antecedents SET actif = 1 - actif WHERE id=? AND patient_id=?')->execute([(int)$_POST['aid'], $id]);
            auditLog('ARCHIVE_ANTECEDENT', (int)$_POST['aid'], 'antecedents');
            $tab = 'antecedents';
        }
        elseif ($a === 'note') {
            $c = trim($_POST['contenu'] ?? '');
            if ($c !== '') {
                $db->prepare('INSERT INTO notes_dossier (patient_id,auteur_id,categorie,contenu) VALUES (?,?,?,?)')
                   ->execute([$id, $user['id'], $_POST['categorie'] ?? 'autre', $c]);
                auditLog('AJOUT_NOTE_DOSSIER', $id, 'notes_dossier');
                $msg = 'success|Note ajoutée.';
            }
            $tab = 'notes';
        }
        elseif ($a === 'constantes' && $canVitals) {
            $f = fn($k) => (isset($_POST[$k]) && $_POST[$k] !== '') ? $_POST[$k] : null;
            $c = ['tension_sys'=>$f('tension_sys'),'tension_dia'=>$f('tension_dia'),'temperature'=>$f('temperature'),'pouls'=>$f('pouls'),
                  'spo2'=>$f('spo2'),'freq_resp'=>$f('freq_resp'),'poids'=>$f('poids'),'taille'=>$f('taille'),'glycemie'=>$f('glycemie')];
            [$prio] = triagePriorite($c);
            $db->prepare('INSERT INTO constantes (patient_id,saisi_par,tension_sys,tension_dia,temperature,pouls,spo2,freq_resp,poids,taille,glycemie,remarque,priorite_suggeree) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
               ->execute([$id,$user['id'],$c['tension_sys'],$c['tension_dia'],$c['temperature'],$c['pouls'],$c['spo2'],$c['freq_resp'],$c['poids'],$c['taille'],$c['glycemie'],trim($_POST['remarque'] ?? '') ?: null,$prio]);
            auditLog('SAISIE_CONSTANTES', $id, 'constantes');
            $msg = 'success|Constantes enregistrées.'; $tab = 'constantes';
        }
    }
}

auditLog('CONSULT_DOSSIER', $id, 'patients');

// ─── Données ─────────────────────────────────────────────────────────────────
$q = fn($sql) => (function() use ($db, $sql, $id) { $s = $db->prepare($sql); $s->execute([$id]); return $s->fetchAll(); });
$antecedents = $q("SELECT a.*, u.nom_complet auteur FROM antecedents a LEFT JOIN users u ON u.id=a.ajoute_par WHERE a.patient_id=? ORDER BY a.actif DESC, a.type='allergie' DESC, a.cree_le DESC")();
$allergies   = array_filter($antecedents, fn($x) => $x['type'] === 'allergie' && $x['actif']);
$constantes  = $q("SELECT c.*, u.nom_complet auteur FROM constantes c LEFT JOIN users u ON u.id=c.saisi_par WHERE c.patient_id=? ORDER BY c.cree_le DESC LIMIT 30")();
$consults    = $q("SELECT c.*, u.nom_complet medecin, s.nom_service FROM consultations c LEFT JOIN users u ON u.id=c.medecin_id LEFT JOIN services s ON s.id=c.service_id WHERE c.patient_id=? ORDER BY c.cree_le DESC")();
$notes       = $q("SELECT n.*, u.nom_complet auteur, u.role FROM notes_dossier n LEFT JOIN users u ON u.id=n.auteur_id WHERE n.patient_id=? ORDER BY n.cree_le DESC")();
$tickets     = $q("SELECT t.*, s.nom_service FROM tickets t JOIN services s ON s.id=t.service_id WHERE t.patient_id=? ORDER BY t.cree_le DESC LIMIT 30")();
$factures    = $q("SELECT * FROM factures WHERE patient_id=? ORDER BY cree_le DESC")();
$ordos = [];
foreach ($q("SELECT * FROM ordonnances WHERE patient_id=? ORDER BY cree_le DESC")() as $o) {
    $l = $db->prepare('SELECT * FROM ordonnance_lignes WHERE ordonnance_id=?'); $l->execute([$o['id']]);
    $ordos[$o['consultation_id'] ?? 0][] = $o + ['lignes' => $l->fetchAll()];
}
$lastV = $constantes[0] ?? null;
$ticketActif = null;
foreach ($tickets as $t) { if (in_array($t['statut_ticket'], ['en_attente','appele','reappele']) && date('Y-m-d', strtotime($t['cree_le'])) === date('Y-m-d')) { $ticketActif = $t; break; } }

$typeLbl = ['medical'=>'Médical','chirurgical'=>'Chirurgical','familial'=>'Familial','allergie'=>'Allergie','traitement'=>'Traitement en cours','autre'=>'Autre'];
$typeIco = ['medical'=>'heart-pulse','chirurgical'=>'scissors','familial'=>'people','allergie'=>'exclamation-triangle-fill','traitement'=>'capsule','autre'=>'journal'];
$csrf = generateCsrfToken();
$pageTitle = 'Dossier ' . $p['nom'] . ' ' . $p['prenom'];
require_once INCLUDES_PATH . '/header.php';
$base = APP_URL . '/modules/dossier/fiche.php?id=' . $id;
?>
<?php if ($msg): [$mt,$mx] = explode('|', $msg, 2); ?><div class="alert alert-<?= $mt ?> py-2"><?= sanitize($mx) ?></div><?php endif; ?>

<div class="hc-card mb-3">
  <div class="d-flex flex-wrap align-items-center gap-3">
    <div class="rounded-circle d-flex align-items-center justify-content-center fw-bold text-white" style="width:64px;height:64px;background:var(--hc-blue-dark);font-size:1.4rem">
      <?= mb_strtoupper(mb_substr($p['prenom'],0,1) . mb_substr($p['nom'],0,1)) ?>
    </div>
    <div class="flex-grow-1">
      <h4 class="mb-0 fw-bold"><?= sanitize($p['nom']) ?> <?= sanitize($p['prenom']) ?></h4>
      <div class="text-muted small">
        IPP <strong><?= sanitize($p['ipp']) ?></strong> &bull;
        <?= $p['sexe'] === 'F' ? 'Femme' : ($p['sexe'] === 'M' ? 'Homme' : 'Sexe non renseigné') ?> &bull;
        <?= date('d/m/Y', strtotime($p['date_naissance'])) ?> (<?= ageFromDob($p['date_naissance']) ?>)
        <?php if ($p['groupe_sanguin']): ?> &bull; Groupe <strong><?= sanitize($p['groupe_sanguin']) ?></strong><?php endif; ?>
        <?php if ($p['telephone']): ?> &bull; <i class="bi bi-telephone"></i> <?= sanitize($p['telephone']) ?><?php endif; ?>
      </div>
    </div>
    <div class="d-flex gap-2 flex-wrap">
      <?php if (can('accueil.gerer')): ?>
      <a class="btn btn-hc-primary btn-sm" href="<?= APP_URL ?>/modules/secretariat/patient_new.php?patient_id=<?= $id ?>"><i class="bi bi-ticket-perforated me-1"></i>Nouvelle visite (ticket)</a>
      <?php endif; ?>
      <?php if (can('file.appeler') && $ticketActif): ?>
      <a class="btn btn-success btn-sm" href="<?= APP_URL ?>/modules/medecin/consultation.php?ticket_id=<?= $ticketActif['id'] ?>"><i class="bi bi-journal-medical me-1"></i>Consulter maintenant</a>
      <?php endif; ?>
      <?php if (moduleActif('rdv') && can('rdv.gerer')): ?>
      <a class="btn btn-outline-primary btn-sm" href="<?= APP_URL ?>/modules/rdv/index.php?patient_id=<?= $id ?>"><i class="bi bi-calendar-plus me-1"></i>Rendez-vous</a>
      <?php endif; ?>
      <?php if (moduleActif('hospitalisation') && can('hospit.admettre')): ?><a class="btn btn-outline-danger btn-sm" href="<?= APP_URL ?>/modules/hospit/admission.php?patient_id=<?= $id ?>"><i class="bi bi-hospital me-1"></i>Hospitaliser</a><?php endif; ?>
      <?php if (can('documents.imprimer')): ?><div class="btn-group btn-group-sm"><a class="btn btn-outline-secondary" target="_blank" href="<?= APP_URL ?>/modules/documents/print.php?type=fiche_patient&id=<?= $id ?>"><i class="bi bi-printer me-1"></i>Imprimer dernière visite</a><button class="btn btn-outline-secondary dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown"></button><ul class="dropdown-menu"><li><a class="dropdown-item" target="_blank" href="<?= APP_URL ?>/modules/documents/print.php?type=fiche_patient&id=<?= $id ?>&full=1">Dossier complet</a></li><?php if (moduleActif('vaccins')): ?><li><a class="dropdown-item" target="_blank" href="<?= APP_URL ?>/modules/documents/print.php?type=carnet_vaccins&id=<?= $id ?>">Carnet de vaccination</a></li><?php endif; ?></ul></div><?php endif; ?>
    </div>
  </div>
  <?php if ($allergies): ?>
  <div class="alert alert-danger mt-3 mb-0 py-2 d-flex gap-2 align-items-start">
    <i class="bi bi-exclamation-triangle-fill fs-5"></i>
    <div><strong>ALLERGIES :</strong>
      <?php foreach ($allergies as $al): ?>
        <span class="badge bg-danger"><?= sanitize($al['libelle']) ?><?= $al['gravite'] === 'severe' ? ' (SÉVÈRE)' : '' ?></span>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>
</div>

<ul class="nav nav-tabs mb-3">
  <?php foreach (['resume'=>['house','Résumé'],'visites'=>['journal-medical','Visites ('.count($consults).')'],'constantes'=>['thermometer-half','Constantes'],
                  'antecedents'=>['clipboard2-heart','Antécédents ('.count(array_filter($antecedents, fn($x)=>$x['actif'])).')'],'notes'=>['chat-left-text','Notes ('.count($notes).')'],
                  'hospit'=>['hospital','Hospitalisations'],'examens'=>['eyedropper','Examens'],'vaccins'=>['shield-plus','Vaccins'],'factures'=>['receipt','Factures']] as $k => [$ic,$lb]):
        if ($k === 'factures' && !moduleActif('facturation')) continue;
        if ($k === 'hospit' && !(moduleActif('hospitalisation') && can('hospit.voir'))) continue;
        if ($k === 'examens' && !(moduleActif('examens') && can('examens.voir'))) continue;
        if ($k === 'vaccins' && !(moduleActif('vaccins') && can('vaccins.voir'))) continue; ?>
  <li class="nav-item"><a class="nav-link <?= $tab === $k ? 'active' : '' ?>" href="<?= $base ?>&tab=<?= $k ?>"><i class="bi bi-<?= $ic ?> me-1"></i><?= $lb ?></a></li>
  <?php endforeach; ?>
</ul>

<?php if ($tab === 'resume'): ?>
<div class="row g-3">
  <div class="col-lg-6">
    <div class="hc-card h-100">
      <div class="hc-card-header"><div class="icon"><i class="bi bi-person-vcard"></i></div><h5>Identité</h5></div>
      <?php if ($canEditId): ?>
      <form method="POST" class="row g-2">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="identite">
        <div class="col-md-6"><label class="form-label small">Nom</label><input class="form-control form-control-sm" name="nom" value="<?= sanitize($p['nom']) ?>" required></div>
        <div class="col-md-6"><label class="form-label small">Prénom</label><input class="form-control form-control-sm" name="prenom" value="<?= sanitize($p['prenom']) ?>" required></div>
        <div class="col-md-4"><label class="form-label small">Sexe</label><select class="form-select form-select-sm" name="sexe"><option value="">—</option><option value="M" <?= $p['sexe']==='M'?'selected':'' ?>>Homme</option><option value="F" <?= $p['sexe']==='F'?'selected':'' ?>>Femme</option></select></div>
        <div class="col-md-4"><label class="form-label small">Naissance</label><input type="date" class="form-control form-control-sm" name="date_naissance" value="<?= sanitize($p['date_naissance']) ?>" required></div>
        <div class="col-md-4"><label class="form-label small">Groupe sanguin</label><select class="form-select form-select-sm" name="groupe_sanguin"><option value="">—</option><?php foreach (['A+','A-','B+','B-','AB+','AB-','O+','O-'] as $g): ?><option <?= $p['groupe_sanguin']===$g?'selected':'' ?>><?= $g ?></option><?php endforeach; ?></select></div>
        <div class="col-md-6"><label class="form-label small">Téléphone</label><input class="form-control form-control-sm" name="telephone" value="<?= sanitize($p['telephone'] ?? '') ?>"></div>
        <div class="col-md-6"><label class="form-label small">Email (facultatif)</label><input type="email" class="form-control form-control-sm" name="email" value="<?= sanitize($p['email'] ?? '') ?>"></div>
        <div class="col-md-6"><label class="form-label small">Adresse / Quartier</label><input class="form-control form-control-sm" name="adresse" value="<?= sanitize($p['adresse'] ?? '') ?>"></div>
        <div class="col-md-6"><label class="form-label small">Profession</label><input class="form-control form-control-sm" name="profession" value="<?= sanitize($p['profession'] ?? '') ?>"></div>
        <div class="col-md-6"><label class="form-label small">Personne à prévenir</label><input class="form-control form-control-sm" name="urgence_nom" value="<?= sanitize($p['urgence_nom'] ?? '') ?>"></div>
        <div class="col-md-6"><label class="form-label small">Tél. personne à prévenir</label><input class="form-control form-control-sm" name="urgence_tel" value="<?= sanitize($p['urgence_tel'] ?? '') ?>"></div>
        <div class="col-12"><button class="btn btn-hc-primary btn-sm"><i class="bi bi-save me-1"></i>Enregistrer</button></div>
      </form>
      <?php else: ?>
      <dl class="row small mb-0">
        <dt class="col-5">Adresse</dt><dd class="col-7"><?= sanitize($p['adresse'] ?? '—') ?></dd>
        <dt class="col-5">Profession</dt><dd class="col-7"><?= sanitize($p['profession'] ?? '—') ?></dd>
        <dt class="col-5">Email</dt><dd class="col-7"><?= sanitize($p['email'] ?? '—') ?></dd>
        <dt class="col-5">À prévenir</dt><dd class="col-7"><?= sanitize(trim(($p['urgence_nom'] ?? '') . ' ' . ($p['urgence_tel'] ?? '')) ?: '—') ?></dd>
      </dl>
      <?php endif; ?>
    </div>
  </div>
  <div class="col-lg-6">
    <div class="hc-card mb-3">
      <div class="hc-card-header"><div class="icon"><i class="bi bi-thermometer-half"></i></div><h5>Dernières constantes</h5></div>
      <?php if ($lastV): ?>
      <div class="row g-2 text-center small">
        <?php foreach ([['Tension', $lastV['tension_sys'] ? $lastV['tension_sys'].'/'.$lastV['tension_dia'] : '—'], ['Temp.', $lastV['temperature'] !== null ? $lastV['temperature'].' °C' : '—'],
                        ['Pouls', $lastV['pouls'] ?? '—'], ['SpO₂', $lastV['spo2'] !== null ? $lastV['spo2'].' %' : '—'], ['Poids', $lastV['poids'] !== null ? $lastV['poids'].' kg' : '—'],
                        ['IMC', imc($lastV['poids'] ? (float)$lastV['poids'] : null, $lastV['taille'] ? (int)$lastV['taille'] : null) ?? '—']] as [$l,$v]): ?>
        <div class="col-4"><div class="border rounded p-2"><div class="text-muted"><?= $l ?></div><div class="fw-bold fs-6"><?= $v ?></div></div></div>
        <?php endforeach; ?>
      </div>
      <div class="text-muted small mt-2">Saisi le <?= date('d/m/Y H:i', strtotime($lastV['cree_le'])) ?> par <?= sanitize($lastV['auteur'] ?? '—') ?></div>
      <?php else: ?><p class="text-muted small mb-0">Aucune constante enregistrée.</p><?php endif; ?>
    </div>
    <div class="hc-card">
      <div class="hc-card-header"><div class="icon"><i class="bi bi-clipboard2-heart"></i></div><h5>Antécédents actifs</h5></div>
      <?php $act = array_filter($antecedents, fn($x) => $x['actif']); if (!$act): ?><p class="text-muted small mb-0">Aucun antécédent renseigné.</p><?php endif; ?>
      <?php foreach (array_slice($act, 0, 8) as $a2): ?>
        <div class="d-flex gap-2 py-1 border-bottom small"><i class="bi bi-<?= $typeIco[$a2['type']] ?> text-<?= $a2['type']==='allergie'?'danger':'primary' ?>"></i>
          <div><strong><?= sanitize($a2['libelle']) ?></strong> <span class="text-muted">— <?= $typeLbl[$a2['type']] ?></span></div></div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<?php elseif ($tab === 'visites'): ?>
<?php if (!$consults): ?><div class="alert alert-light border">Aucune consultation enregistrée pour ce patient.</div><?php endif; ?>
<div class="accordion" id="acc">
<?php foreach ($consults as $i => $c): ?>
  <div class="accordion-item">
    <h2 class="accordion-header"><button class="accordion-button <?= $i ? 'collapsed' : '' ?>" data-bs-toggle="collapse" data-bs-target="#c<?= $c['id'] ?>">
      <strong class="me-2"><?= date('d/m/Y H:i', strtotime($c['cree_le'])) ?></strong> — <?= sanitize($c['motif'] ?: 'Consultation') ?>
      <span class="text-muted ms-2 small">Dr <?= sanitize($c['medecin'] ?? '—') ?> · <?= sanitize($c['nom_service'] ?? '') ?></span></button></h2>
    <div id="c<?= $c['id'] ?>" class="accordion-collapse collapse <?= $i ? '' : 'show' ?>" data-bs-parent="#acc"><div class="accordion-body small">
      <?php foreach (['anamnese'=>'Anamnèse / Plaintes','examen_clinique'=>'Examen clinique','diagnostic'=>'Diagnostic','conduite'=>'Conduite à tenir'] as $k=>$l): if ($c[$k]): ?>
        <div class="mb-2"><div class="fw-semibold text-primary"><?= $l ?></div><div><?= nl2br(sanitize($c[$k])) ?></div></div>
      <?php endif; endforeach; ?>
      <?php foreach ($db->query('SELECT id,repos_jours,cree_le FROM certificats WHERE consultation_id=' . (int)$c['id'])->fetchAll() as $ce): ?><div class="border rounded p-2 mt-2 d-flex justify-content-between"><span><i class="bi bi-file-earmark-medical me-1"></i><strong>Certificat médical</strong> — repos : <?= (int)$ce['repos_jours'] ?> j</span><?php if (can('documents.imprimer')): ?><a class="btn btn-sm btn-outline-secondary" target="_blank" href="<?= APP_URL ?>/modules/documents/print.php?type=certificat&id=<?= $ce['id'] ?>"><i class="bi bi-printer"></i> Imprimer</a><?php endif; ?></div><?php endforeach; ?>
      <?php foreach ($ordos[$c['id']] ?? [] as $o): ?>
        <div class="border rounded p-2 mt-2"><div class="d-flex justify-content-between"><strong><i class="bi bi-capsule me-1"></i>Ordonnance</strong>
          <a class="btn btn-sm btn-outline-secondary" target="_blank" href="<?= APP_URL ?>/modules/documents/print.php?type=ordonnance&id=<?= $o['id'] ?>"><i class="bi bi-printer"></i> Imprimer</a></div>
          <ul class="mb-0 mt-1"><?php foreach ($o['lignes'] as $l): ?><li><strong><?= sanitize($l['medicament']) ?></strong> — <?= sanitize($l['posologie'] ?? '') ?> <?= $l['duree'] ? '· ' . sanitize($l['duree']) : '' ?></li><?php endforeach; ?></ul></div>
      <?php endforeach; ?>
    </div></div>
  </div>
<?php endforeach; ?>
</div>

<?php elseif ($tab === 'constantes'): ?>
<div class="row g-3">
  <?php if ($canVitals): ?>
  <div class="col-lg-4"><div class="hc-card">
    <div class="hc-card-header"><div class="icon"><i class="bi bi-plus-circle"></i></div><h5>Nouvelle prise</h5></div>
    <form method="POST" class="row g-2"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="constantes">
      <div class="col-6"><label class="form-label small">Tension sys.</label><input type="number" class="form-control form-control-sm" name="tension_sys"></div>
      <div class="col-6"><label class="form-label small">Tension dia.</label><input type="number" class="form-control form-control-sm" name="tension_dia"></div>
      <div class="col-6"><label class="form-label small">Température °C</label><input type="number" step="0.1" class="form-control form-control-sm" name="temperature"></div>
      <div class="col-6"><label class="form-label small">Pouls /min</label><input type="number" class="form-control form-control-sm" name="pouls"></div>
      <div class="col-6"><label class="form-label small">SpO₂ %</label><input type="number" class="form-control form-control-sm" name="spo2"></div>
      <div class="col-6"><label class="form-label small">Fréq. resp.</label><input type="number" class="form-control form-control-sm" name="freq_resp"></div>
      <div class="col-6"><label class="form-label small">Poids kg</label><input type="number" step="0.1" class="form-control form-control-sm" name="poids"></div>
      <div class="col-6"><label class="form-label small">Taille cm</label><input type="number" class="form-control form-control-sm" name="taille"></div>
      <div class="col-12"><label class="form-label small">Glycémie g/L</label><input type="number" step="0.01" class="form-control form-control-sm" name="glycemie"></div>
      <div class="col-12"><input class="form-control form-control-sm" name="remarque" placeholder="Remarque"></div>
      <div class="col-12"><button class="btn btn-hc-primary btn-sm w-100">Enregistrer</button></div>
    </form></div></div>
  <?php endif; ?>
  <div class="<?= $canVitals ? 'col-lg-8' : 'col-12' ?>"><div class="hc-card"><div class="table-responsive">
    <table class="table table-hc table-sm mb-0"><thead><tr><th>Date</th><th>Tension</th><th>T°</th><th>Pouls</th><th>SpO₂</th><th>Poids</th><th>IMC</th><th>Gly.</th><th>Priorité</th><th>Par</th></tr></thead><tbody>
    <?php foreach ($constantes as $c): ?><tr>
      <td><?= date('d/m/y H:i', strtotime($c['cree_le'])) ?></td><td><?= $c['tension_sys'] ? $c['tension_sys'].'/'.$c['tension_dia'] : '—' ?></td>
      <td><?= $c['temperature'] ?? '—' ?></td><td><?= $c['pouls'] ?? '—' ?></td><td><?= $c['spo2'] ?? '—' ?></td><td><?= $c['poids'] ?? '—' ?></td>
      <td><?= imc($c['poids'] ? (float)$c['poids'] : null, $c['taille'] ? (int)$c['taille'] : null) ?? '—' ?></td><td><?= $c['glycemie'] ?? '—' ?></td>
      <td><?= priorityBadge($c['priorite_suggeree']) ?></td><td class="small"><?= sanitize($c['auteur'] ?? '') ?></td></tr>
    <?php endforeach; if (!$constantes): ?><tr><td colspan="10" class="text-muted text-center">Aucune donnée</td></tr><?php endif; ?></tbody></table></div></div></div>
</div>

<?php elseif ($tab === 'antecedents'): ?>
<div class="row g-3">
  <div class="col-lg-4"><div class="hc-card">
    <div class="hc-card-header"><div class="icon"><i class="bi bi-plus-circle"></i></div><h5>Ajouter au dossier</h5></div>
    <form method="POST" class="row g-2"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="antecedent">
      <div class="col-12"><label class="form-label small">Type</label><select class="form-select form-select-sm" name="type" id="ante-type"><?php foreach ($typeLbl as $k=>$l): ?><option value="<?= $k ?>"><?= $l ?></option><?php endforeach; ?></select></div>
      <div class="col-12"><label class="form-label small">Intitulé</label><input class="form-control form-control-sm" name="libelle" placeholder="Ex : Diabète type 2, Pénicilline, Appendicectomie…" required></div>
      <div class="col-6"><label class="form-label small">Depuis / Date</label><input class="form-control form-control-sm" name="date_debut" placeholder="2019"></div>
      <div class="col-6"><label class="form-label small">Gravité (allergie)</label><select class="form-select form-select-sm" name="gravite"><option value="">—</option><option value="legere">Légère</option><option value="moderee">Modérée</option><option value="severe">Sévère</option></select></div>
      <div class="col-12"><textarea class="form-control form-control-sm" name="details" rows="2" placeholder="Détails"></textarea></div>
      <div class="col-12"><button class="btn btn-hc-primary btn-sm w-100">Ajouter</button></div>
    </form></div></div>
  <div class="col-lg-8"><div class="hc-card">
    <?php foreach ($typeLbl as $tk => $tl): $items = array_filter($antecedents, fn($x) => $x['type'] === $tk); if (!$items) continue; ?>
      <h6 class="mt-2"><i class="bi bi-<?= $typeIco[$tk] ?> me-1"></i><?= $tl ?></h6>
      <?php foreach ($items as $a2): ?>
      <div class="d-flex justify-content-between align-items-start border-bottom py-2 <?= $a2['actif'] ? '' : 'opacity-50' ?>">
        <div class="small"><strong><?= sanitize($a2['libelle']) ?></strong>
          <?php if ($a2['gravite']): ?><span class="badge bg-<?= $a2['gravite']==='severe'?'danger':($a2['gravite']==='moderee'?'warning text-dark':'secondary') ?>"><?= $a2['gravite'] ?></span><?php endif; ?>
          <?php if ($a2['date_debut']): ?><span class="text-muted"> · <?= sanitize($a2['date_debut']) ?></span><?php endif; ?>
          <?php if ($a2['details']): ?><div class="text-muted"><?= nl2br(sanitize($a2['details'])) ?></div><?php endif; ?>
          <div class="text-muted" style="font-size:11px">Ajouté le <?= date('d/m/Y', strtotime($a2['cree_le'])) ?> par <?= sanitize($a2['auteur'] ?? '—') ?></div></div>
        <form method="POST"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="antecedent_toggle"><input type="hidden" name="aid" value="<?= $a2['id'] ?>">
          <button class="btn btn-sm btn-outline-secondary"><?= $a2['actif'] ? 'Archiver' : 'Réactiver' ?></button></form>
      </div>
      <?php endforeach; endforeach; if (!$antecedents): ?><p class="text-muted mb-0">Aucun antécédent renseigné.</p><?php endif; ?>
  </div></div>
</div>

<?php elseif ($tab === 'notes'): ?>
<div class="row g-3">
  <div class="col-lg-4"><div class="hc-card">
    <div class="hc-card-header"><div class="icon"><i class="bi bi-plus-circle"></i></div><h5>Ajouter une note</h5></div>
    <form method="POST"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="note">
      <select class="form-select form-select-sm mb-2" name="categorie"><option value="soin">Soin</option><option value="laboratoire">Laboratoire</option><option value="suivi">Suivi</option><option value="administratif">Administratif</option><option value="autre">Autre</option></select>
      <textarea class="form-control mb-2" name="contenu" rows="5" placeholder="Information à ajouter au dossier…" required></textarea>
      <button class="btn btn-hc-primary btn-sm w-100">Ajouter la note</button></form></div></div>
  <div class="col-lg-8"><div class="hc-card">
    <?php foreach ($notes as $n): ?><div class="border-bottom py-2"><div class="small text-muted"><span class="badge bg-light text-dark border"><?= sanitize($n['categorie']) ?></span> <?= date('d/m/Y H:i', strtotime($n['cree_le'])) ?> — <strong><?= sanitize($n['auteur'] ?? '—') ?></strong> (<?= sanitize($n['role'] ?? '') ?>)</div><div><?= nl2br(sanitize($n['contenu'])) ?></div></div>
    <?php endforeach; if (!$notes): ?><p class="text-muted mb-0">Aucune note.</p><?php endif; ?>
  </div></div>
</div>

<?php elseif ($tab === 'hospit'): $hs = $db->prepare("SELECT h.*, c.numero ch FROM hospitalisations h LEFT JOIN chambres c ON c.id=h.chambre_id WHERE h.patient_id=? AND h.statut<>'annulee' ORDER BY h.cree_le DESC"); $hs->execute([$id]); $hs = $hs->fetchAll(); ?>
<div class="hc-card"><table class="table table-hc mb-0"><thead><tr><th>Entrée</th><th>Sortie</th><th>Chambre</th><th>Motif</th><th>Statut</th><th></th></tr></thead><tbody><?php foreach ($hs as $h): ?><tr><td><?= $h['date_entree'] ? date('d/m/Y', strtotime($h['date_entree'])) : '—' ?></td><td><?= $h['date_sortie'] ? date('d/m/Y', strtotime($h['date_sortie'])) : '—' ?></td><td><?= sanitize($h['ch'] ?? '') ?></td><td><?= sanitize($h['motif'] ?? '') ?></td><td><span class="badge bg-secondary"><?= sanitize($h['statut']) ?></span></td><td><a class="btn btn-sm btn-outline-primary" href="<?= APP_URL ?>/modules/hospit/<?= $h['statut'] === 'demandee' ? 'admission' : 'sejour' ?>.php?id=<?= $h['id'] ?>">Ouvrir</a></td></tr><?php endforeach; if (!$hs) echo '<tr><td colspan="6" class="text-center text-muted">Aucune hospitalisation</td></tr>'; ?></tbody></table></div>
<?php elseif ($tab === 'examens'): $xs = $db->prepare('SELECT * FROM examens_prescrits WHERE patient_id=? ORDER BY cree_le DESC'); $xs->execute([$id]); $xs = $xs->fetchAll(); ?>
<div class="hc-card"><table class="table table-hc mb-0"><thead><tr><th>Date</th><th>Examen</th><th>Statut</th><th>Résultat</th><th></th></tr></thead><tbody><?php foreach ($xs as $x): ?><tr><td><?= date('d/m/Y', strtotime($x['cree_le'])) ?></td><td><?= sanitize($x['libelle']) ?></td><td><span class="badge bg-secondary"><?= sanitize($x['statut']) ?></span></td><td><?= sanitize($x['resultat'] ?? '') ?></td><td><?php if ($x['statut'] === 'valide' && can('documents.imprimer')): ?><a class="btn btn-sm btn-outline-secondary" target="_blank" href="<?= APP_URL ?>/modules/documents/print.php?type=resultats&id=<?= $x['id'] ?>"><i class="bi bi-printer"></i></a><?php endif; ?></td></tr><?php endforeach; if (!$xs) echo '<tr><td colspan="5" class="text-center text-muted">Aucun examen</td></tr>'; ?></tbody></table></div>
<?php elseif ($tab === 'vaccins'): $vx = $db->prepare('SELECT vc.*, v.nom, v.nb_doses FROM vaccinations vc JOIN vaccins_catalogue v ON v.id=vc.vaccin_id WHERE vc.patient_id=? ORDER BY vc.date_vaccin DESC'); $vx->execute([$id]); $vx = $vx->fetchAll(); ?>
<div class="hc-card"><div class="d-flex justify-content-between mb-2"><h6 class="fw-bold mb-0">Carnet de vaccination</h6><?php if (can('vaccins.administrer')): ?><a class="btn btn-sm btn-hc-primary" href="<?= APP_URL ?>/modules/vaccins/index.php?patient_id=<?= $id ?>">Enregistrer une dose</a><?php endif; ?></div><table class="table table-hc mb-0"><thead><tr><th>Date</th><th>Vaccin</th><th>Dose</th><th>Lot</th><th>Prochaine</th></tr></thead><tbody><?php foreach ($vx as $v): ?><tr><td><?= date('d/m/Y', strtotime($v['date_vaccin'])) ?></td><td><?= sanitize($v['nom']) ?></td><td><?= $v['dose_num'] ?>/<?= $v['nb_doses'] ?></td><td><?= sanitize($v['lot'] ?? '') ?></td><td><?= $v['prochaine_dose'] ? date('d/m/Y', strtotime($v['prochaine_dose'])) : '—' ?></td></tr><?php endforeach; if (!$vx) echo '<tr><td colspan="5" class="text-center text-muted">Aucune vaccination</td></tr>'; ?></tbody></table></div>
<?php elseif ($tab === 'factures' && moduleActif('facturation')): ?>
<div class="hc-card"><div class="table-responsive"><table class="table table-hc mb-0"><thead><tr><th>N°</th><th>Date</th><th>Total</th><th>Payé</th><th>Statut</th><th></th></tr></thead><tbody>
<?php foreach ($factures as $f): ?><tr><td><?= sanitize($f['numero']) ?></td><td><?= date('d/m/Y', strtotime($f['cree_le'])) ?></td><td><?= money($f['total']) ?></td><td><?= money($f['montant_paye']) ?></td><td><?= statutFactureBadge($f['statut']) ?></td>
<td><a class="btn btn-sm btn-outline-primary" href="<?= APP_URL ?>/modules/caisse/facture.php?id=<?= $f['id'] ?>" target="_blank">Voir</a></td></tr>
<?php endforeach; if (!$factures): ?><tr><td colspan="6" class="text-center text-muted">Aucune facture</td></tr><?php endif; ?></tbody></table></div></div>
<?php endif; ?>

<?php require_once INCLUDES_PATH . '/footer.php'; ?>
