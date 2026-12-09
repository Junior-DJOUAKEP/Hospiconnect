<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
requireAuth();requirePerm('constantes.saisir');
requireModule('triage');
$user = currentUser(); $db = getDB();
$tid = (int)($_GET['ticket_id'] ?? 0);
$st = $db->prepare('SELECT t.*, p.nom, p.prenom, p.date_naissance, p.sexe FROM tickets t JOIN patients p ON p.id=t.patient_id WHERE t.id=?');
$st->execute([$tid]); $t = $st->fetch();
if (!$t) redirect(APP_URL . '/modules/infirmier/dashboard.php');

$res = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    $f = fn($k) => (isset($_POST[$k]) && $_POST[$k] !== '') ? $_POST[$k] : null;
    $c = ['tension_sys'=>$f('tension_sys'),'tension_dia'=>$f('tension_dia'),'temperature'=>$f('temperature'),'pouls'=>$f('pouls'),'spo2'=>$f('spo2'),
          'freq_resp'=>$f('freq_resp'),'poids'=>$f('poids'),'taille'=>$f('taille'),'glycemie'=>$f('glycemie')];
    [$sug, $raisons] = triagePriorite($c);
    $final = in_array($_POST['priorite'] ?? '', ['standard','prioritaire','urgence']) ? $_POST['priorite'] : $sug;
    $db->prepare('INSERT INTO constantes (patient_id,ticket_id,saisi_par,tension_sys,tension_dia,temperature,pouls,spo2,freq_resp,poids,taille,glycemie,remarque,priorite_suggeree) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
       ->execute([$t['patient_id'],$tid,$user['id'],$c['tension_sys'],$c['tension_dia'],$c['temperature'],$c['pouls'],$c['spo2'],$c['freq_resp'],$c['poids'],$c['taille'],$c['glycemie'],trim($_POST['remarque'] ?? '') ?: null,$sug]);
    if ($final !== $t['niveau_priorite']) {
        $db->prepare('UPDATE tickets SET niveau_priorite=? WHERE id=?')->execute([$final, $tid]);
        auditLog('TRIAGE_CHANGE_PRIORITE', $tid, 'tickets', ['de' => $t['niveau_priorite'], 'vers' => $final, 'raisons' => $raisons]);
    }
    auditLog('TRIAGE', $tid, 'tickets');
    redirect(APP_URL . '/modules/infirmier/dashboard.php?ok=1');
}
$csrf = generateCsrfToken();
$pageTitle = 'Triage ' . $t['numero_ticket'];
require_once INCLUDES_PATH . '/header.php';
?>
<div class="d-flex align-items-center gap-2 mb-3"><a href="<?= APP_URL ?>/modules/infirmier/dashboard.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left"></i></a>
<h4 class="mb-0 fw-bold" style="color:var(--hc-blue-dark)">Triage — <?= sanitize($t['numero_ticket']) ?> · <?= sanitize($t['nom'] . ' ' . $t['prenom']) ?> <small class="text-muted">(<?= ageFromDob($t['date_naissance']) ?>)</small></h4>
<a class="btn btn-sm btn-outline-primary ms-auto" target="_blank" href="<?= APP_URL ?>/modules/dossier/fiche.php?id=<?= $t['patient_id'] ?>"><i class="bi bi-folder2-open"></i> Dossier</a></div>
<form method="POST" class="hc-card" id="f"><input type="hidden" name="csrf_token" value="<?= $csrf ?>">
<div class="row g-3">
<?php foreach ([['tension_sys','Tension systolique','mmHg','1'],['tension_dia','Tension diastolique','mmHg','1'],['temperature','Température','°C','0.1'],['pouls','Pouls','/min','1'],['spo2','SpO₂','%','1'],['freq_resp','Fréq. respiratoire','/min','1'],['poids','Poids','kg','0.1'],['taille','Taille','cm','1'],['glycemie','Glycémie','g/L','0.01']] as [$n,$l,$u,$stp]): ?>
  <div class="col-6 col-md-4"><label class="form-label"><?= $l ?> <small class="text-muted"><?= $u ?></small></label><input type="number" step="<?= $stp ?>" class="form-control tri" name="<?= $n ?>" id="<?= $n ?>"></div>
<?php endforeach; ?>
  <div class="col-12"><input class="form-control" name="remarque" placeholder="Remarque (douleur, signes associés…)"></div>
  <div class="col-12"><div class="alert alert-info py-2 mb-2" id="sug">Priorité suggérée : <strong>standard</strong></div>
    <label class="form-label">Priorité retenue</label>
    <select class="form-select w-auto" name="priorite" id="prio"><?php foreach (['standard','prioritaire','urgence'] as $p): ?><option value="<?= $p ?>" <?= $p === $t['niveau_priorite'] ? 'selected' : '' ?>><?= ucfirst($p) ?></option><?php endforeach; ?></select>
    <div class="form-text">La suggestion est une aide (seuils cliniques simples) : la décision reste celle de l'infirmier(ère).</div></div>
  <div class="col-12"><button class="btn btn-hc-primary btn-lg"><i class="bi bi-check2-circle me-1"></i>Enregistrer le triage</button></div>
</div></form>
<script>
var order={standard:0,prioritaire:1,urgence:2},names=['standard','prioritaire','urgence'];
function v(id){var x=document.getElementById(id).value;return x===''?null:parseFloat(x);}
function calc(){var n=0,r=[];
 function up(l,t){if(l>n)n=l;r.push(t);}
 var s=v('spo2'),t=v('temperature'),ts=v('tension_sys'),p=v('pouls'),fr=v('freq_resp'),g=v('glycemie');
 if(s!==null){if(s<90)up(2,'SpO₂ '+s);else if(s<94)up(1,'SpO₂ '+s);}
 if(t!==null){if(t>=40||t<35)up(2,'T° '+t);else if(t>=38.5)up(1,'Fièvre '+t);}
 if(ts!==null){if(ts>=180||ts<80)up(2,'TA '+ts);else if(ts>=160||ts<90)up(1,'TA '+ts);}
 if(p!==null){if(p>=140||p<40)up(2,'Pouls '+p);else if(p>=120||p<50)up(1,'Pouls '+p);}
 if(fr!==null){if(fr>=30||fr<8)up(2,'FR '+fr);else if(fr>=24)up(1,'FR '+fr);}
 if(g!==null){if(g<0.5||g>=4)up(2,'Glycémie '+g);else if(g<0.7||g>=2.5)up(1,'Glycémie '+g);}
 var box=document.getElementById('sug');box.className='alert py-2 mb-2 alert-'+['success','warning','danger'][n];
 box.innerHTML='Priorité suggérée : <strong>'+names[n]+'</strong>'+(r.length?' — '+r.join(', '):'');
 var sel=document.getElementById('prio');if(order[sel.value]<n)sel.value=names[n];}
document.querySelectorAll('.tri').forEach(function(e){e.addEventListener('input',calc);});
</script>
<?php require_once INCLUDES_PATH . '/footer.php'; ?>
