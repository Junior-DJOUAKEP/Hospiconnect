<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';

requireAuth();requirePerm('stats.voir');
$db = getDB();

// Période sélectionnée
$periode = $_GET['periode'] ?? 'jour';
$dateSQL = match($periode) {
    'semaine' => 'DATE(t.cree_le) >= CURDATE() - INTERVAL 7 DAY',
    'mois'    => 'DATE(t.cree_le) >= CURDATE() - INTERVAL 30 DAY',
    default   => 'DATE(t.cree_le) = CURDATE()',
};

// Temps d'attente moyen par service
$attenteMoyenne = $db->query("
    SELECT s.nom_service, s.code_prefixe,
           COUNT(t.id) as total,
           AVG(TIMESTAMPDIFF(MINUTE, t.cree_le, IFNULL(t.appele_le, NOW()))) as attente_moy,
           SUM(t.statut_ticket='absent') as absents,
           SUM(t.statut_ticket='termine') as termines
    FROM services s
    LEFT JOIN tickets t ON t.service_id=s.id AND $dateSQL
    WHERE s.actif=1
    GROUP BY s.id
    ORDER BY attente_moy DESC
")->fetchAll();

// Affluence par heure (aujourd'hui seulement)
$affluence = $db->query("
    SELECT HOUR(cree_le) as heure, COUNT(*) as total
    FROM tickets
    WHERE DATE(cree_le) = CURDATE()
    GROUP BY HOUR(cree_le)
    ORDER BY heure
")->fetchAll();

// Patients les plus longs en attente (alertes)
$alertes = $db->query("
    SELECT t.numero_ticket, t.niveau_priorite, t.cree_le,
           TIMESTAMPDIFF(MINUTE, t.cree_le, NOW()) as wait,
           p.nom, p.prenom, s.nom_service
    FROM tickets t
    JOIN patients p ON p.id=t.patient_id
    JOIN services s ON s.id=t.service_id
    WHERE t.statut_ticket='en_attente'
      AND TIMESTAMPDIFF(MINUTE, t.cree_le, NOW()) >= " . WAIT_ALERT_MINUTES . "
    ORDER BY wait DESC
    LIMIT 20
")->fetchAll();

// Emails du jour
$emailStats = $db->query("
    SELECT type_email, statut, COUNT(*) as total
    FROM email_logs
    WHERE DATE(envoye_le) = CURDATE()
    GROUP BY type_email, statut
")->fetchAll();

// Transferts du jour
$transferts = $db->query("
    SELECT COUNT(*) as total FROM audit_logs
    WHERE action='TRANSFERT_TICKET' AND DATE(cree_le)=CURDATE()
")->fetchColumn();

// Données pour graphique affluence (JSON)
$heures = array_fill(0, 24, 0);
foreach ($affluence as $a) { $heures[(int)$a['heure']] = (int)$a['total']; }

// Prévision d'affluence : moyenne des 8 derniers mêmes jours de semaine, par heure
$prevRows = $db->query("
    SELECT HOUR(cree_le) h, COUNT(*) / COUNT(DISTINCT DATE(cree_le)) moy
    FROM tickets
    WHERE DAYOFWEEK(cree_le) = DAYOFWEEK(CURDATE()) AND DATE(cree_le) < CURDATE() AND cree_le >= CURDATE() - INTERVAL 56 DAY
    GROUP BY h")->fetchAll();
$prevision = array_fill(0, 24, 0);
foreach ($prevRows as $r) $prevision[(int)$r['h']] = round($r['moy'], 1);
$nbJoursRef = (int)$db->query("SELECT COUNT(DISTINCT DATE(cree_le)) FROM tickets WHERE DAYOFWEEK(cree_le)=DAYOFWEEK(CURDATE()) AND DATE(cree_le)<CURDATE() AND cree_le >= CURDATE() - INTERVAL 56 DAY")->fetchColumn();
$heurePointe = array_search(max($prevision), $prevision);

// Satisfaction
$sat = $db->query("SELECT ROUND(AVG(note),1) moy, COUNT(*) n FROM satisfaction")->fetch();
$satDist = $db->query("SELECT note, COUNT(*) n FROM satisfaction GROUP BY note")->fetchAll(PDO::FETCH_KEY_PAIR);
$derniersAvis = $db->query("SELECT s.note, s.commentaire, s.cree_le, t.numero_ticket FROM satisfaction s JOIN tickets t ON t.id=s.ticket_id WHERE s.commentaire IS NOT NULL ORDER BY s.cree_le DESC LIMIT 5")->fetchAll();

// Export CSV
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="hospiconnect_stats_' . date('Y-m-d') . '.csv"');
    echo "\xEF\xBB\xBF"; // BOM UTF-8
    echo "Service;Total tickets;Attente moyenne (min);Terminés;Absents\n";
    foreach ($attenteMoyenne as $r) {
        echo sanitize($r['nom_service']) . ';' . $r['total'] . ';' . round($r['attente_moy'] ?? 0) . ';' . $r['termines'] . ';' . $r['absents'] . "\n";
    }
    exit;
}

$pageTitle = 'Statistiques';
require_once INCLUDES_PATH . '/header.php';
?>
<div class="d-flex align-items-center gap-2 mb-4 flex-wrap">
  <a href="<?= APP_URL ?>/modules/admin/dashboard.php" class="btn btn-sm btn-outline-secondary">
    <i class="bi bi-arrow-left"></i>
  </a>
  <h4 class="mb-0 fw-bold" style="color:var(--hc-blue-dark)">
    <i class="bi bi-bar-chart me-2"></i>Statistiques
  </h4>
  <div class="ms-auto btn-group">
    <?php foreach (['jour'=>'Aujourd\'hui','semaine'=>'7 jours','mois'=>'30 jours'] as $k=>$l): ?>
    <a href="?periode=<?= $k ?>" class="btn btn-sm <?= $periode===$k ? 'btn-primary' : 'btn-outline-primary' ?>"><?= $l ?></a>
    <?php endforeach; ?>
  </div>
  <a href="?periode=<?= $periode ?>&export=csv" class="btn btn-sm btn-outline-success">
    <i class="bi bi-download me-1"></i>Export CSV
  </a>
</div>


<!-- Alertes temps d'attente -->
<?php if (!empty($alertes)): ?>
<div class="alert alert-danger mb-3">
  <i class="bi bi-exclamation-triangle-fill me-2"></i>
  <strong><?= count($alertes) ?> patient(s) en attente depuis plus de <?= WAIT_ALERT_MINUTES ?> minutes !</strong>
</div>
<div class="hc-card mb-4">
  <div class="hc-card-header">
    <div class="icon" style="background:#fee2e2;color:#991b1b"><i class="bi bi-alarm"></i></div>
    <h5>Alertes — Attentes prolongées</h5>
  </div>
  <div class="table-responsive">
    <table class="table table-hc table-sm mb-0">
      <thead><tr><th>Ticket</th><th>Patient</th><th>Service</th><th>Priorité</th><th>Attente</th></tr></thead>
      <tbody>
        <?php foreach ($alertes as $a): ?>
        <tr>
          <td><span class="fw-bold text-danger"><?= sanitize($a['numero_ticket']) ?></span></td>
          <td><?= sanitize($a['nom']) ?> <?= sanitize($a['prenom']) ?></td>
          <td><?= sanitize($a['nom_service']) ?></td>
          <td><?= priorityBadge($a['niveau_priorite']) ?></td>
          <td><span class="wait-danger fw-bold"><i class="bi bi-clock me-1"></i><?= $a['wait'] ?> min</span></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<div class="row g-3 mb-4">
  <!-- Graphique affluence -->
  <div class="col-lg-8">
    <div class="hc-card">
      <div class="hc-card-header">
        <div class="icon"><i class="bi bi-graph-up"></i></div>
        <h5>Affluence par heure — Aujourd'hui</h5>
      </div>
      <canvas id="chart-affluence" height="120"></canvas>
    </div>
  </div>

  <!-- Emails & Transferts -->
  <div class="col-lg-4">
    <div class="hc-card mb-3">
      <div class="hc-card-header">
        <div class="icon" style="background:#d1fae5;color:#065f46"><i class="bi bi-envelope-check"></i></div>
        <h5>Emails aujourd'hui</h5>
      </div>
      <?php
      $emailSent = 0; $emailFail = 0;
      foreach ($emailStats as $e) {
          if ($e['statut'] === 'envoye') $emailSent += $e['total'];
          else $emailFail += $e['total'];
      }
      ?>
      <div class="d-flex gap-3 text-center">
        <div class="flex-fill">
          <div class="fs-3 fw-bold text-success"><?= $emailSent ?></div>
          <small class="text-muted">Envoyés</small>
        </div>
        <div class="flex-fill">
          <div class="fs-3 fw-bold text-danger"><?= $emailFail ?></div>
          <small class="text-muted">Échoués</small>
        </div>
        <div class="flex-fill">
          <div class="fs-3 fw-bold text-primary"><?= $transferts ?></div>
          <small class="text-muted">Transferts</small>
        </div>
      </div>
    </div>

    <div class="hc-card">
      <div class="hc-card-header">
        <div class="icon"><i class="bi bi-pie-chart"></i></div>
        <h5>Taux résolution</h5>
      </div>
      <?php
      $totalAll  = array_sum(array_column($attenteMoyenne, 'total'));
      $totalTerm = array_sum(array_column($attenteMoyenne, 'termines'));
      $tauxRes   = $totalAll > 0 ? round($totalTerm / $totalAll * 100) : 0;
      ?>
      <div class="text-center">
        <div class="display-4 fw-bold text-<?= $tauxRes >= 70 ? 'success' : ($tauxRes >= 40 ? 'warning' : 'danger') ?>">
          <?= $tauxRes ?>%
        </div>
        <small class="text-muted">consultations terminées / total</small>
      </div>
    </div>
  </div>
</div>

<!-- Tableau par service -->
<div class="hc-card">
  <div class="hc-card-header">
    <div class="icon"><i class="bi bi-table"></i></div>
    <h5>Performances par service</h5>
  </div>
  <div class="table-responsive">
    <table class="table table-hc table-hover mb-0">
      <thead>
        <tr><th>Service</th><th>Total tickets</th><th>Attente moy.</th><th>Terminés</th><th>Absents</th><th>Taux résol.</th></tr>
      </thead>
      <tbody>
        <?php foreach ($attenteMoyenne as $r): ?>
        <tr>
          <td class="fw-semibold"><?= sanitize($r['nom_service']) ?> <code class="text-muted">(<?= sanitize($r['code_prefixe']) ?>)</code></td>
          <td><?= (int)$r['total'] ?></td>
          <td>
            <?php $moy = round($r['attente_moy'] ?? 0); ?>
            <span class="<?= $moy >= WAIT_ALERT_MINUTES ? 'wait-danger' : ($moy >= 20 ? 'wait-warn' : 'wait-ok') ?> fw-bold">
              <?= $moy ?> min
            </span>
          </td>
          <td><?= (int)$r['termines'] ?></td>
          <td><?= (int)$r['absents'] ?></td>
          <td>
            <?php $taux = $r['total'] > 0 ? round($r['termines'] / $r['total'] * 100) : 0; ?>
            <div class="progress" style="height:8px;min-width:80px">
              <div class="progress-bar bg-<?= $taux >= 70 ? 'success' : ($taux >= 40 ? 'warning' : 'danger') ?>"
                   style="width:<?= $taux ?>%"></div>
            </div>
            <small><?= $taux ?>%</small>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-lg-8"><div class="hc-card">
    <div class="hc-card-header"><div class="icon"><i class="bi bi-magic"></i></div><h5>Prévision d'affluence — ce jour de la semaine</h5></div>
    <?php if ($nbJoursRef >= 1 && max($prevision) > 0): ?>
      <p class="small text-muted mb-2">Moyenne sur les <?= $nbJoursRef ?> dernier(s) même(s) jour(s). Pic attendu vers <strong><?= $heurePointe ?>h</strong> (~<?= max($prevision) ?> patients) — prévoir le personnel en conséquence.</p>
      <canvas id="chart-prevision" height="90"></canvas>
    <?php else: ?><p class="text-muted mb-0">Pas encore assez d'historique : la prévision apparaîtra après quelques jours d'activité.</p><?php endif; ?>
  </div></div>
  <div class="col-lg-4"><div class="hc-card h-100">
    <div class="hc-card-header"><div class="icon"><i class="bi bi-star"></i></div><h5>Satisfaction patients</h5></div>
    <?php if ((int)$sat['n'] > 0): ?>
      <div class="text-center"><div class="display-5 fw-bold text-warning"><?= $sat['moy'] ?>/5</div><small class="text-muted"><?= (int)$sat['n'] ?> avis</small></div>
      <?php for ($i = 5; $i >= 1; $i--): $n = (int)($satDist[$i] ?? 0); $pc = $sat['n'] ? round($n / $sat['n'] * 100) : 0; ?>
      <div class="d-flex align-items-center gap-2 small"><span><?= $i ?>★</span><div class="progress flex-grow-1" style="height:8px"><div class="progress-bar bg-warning" style="width:<?= $pc ?>%"></div></div><span><?= $n ?></span></div>
      <?php endfor; foreach ($derniersAvis as $av): ?><div class="small border-top mt-2 pt-1 text-muted">« <?= sanitize($av['commentaire']) ?> » <span class="text-warning"><?= str_repeat('★', (int)$av['note']) ?></span></div><?php endforeach; ?>
    <?php else: ?><p class="text-muted mb-0">Aucun avis pour l'instant.</p><?php endif; ?>
  </div></div>
</div>

<?php
// ─── Vue d'ensemble clinique (30 jours) ───
$q1 = fn($sql) => (int)$db->query($sql)->fetchColumn();
$nbNouveaux = $q1('SELECT COUNT(*) FROM patients WHERE cree_le >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)');
$sexes = $db->query("SELECT COALESCE(sexe,'?') s, COUNT(*) n FROM patients GROUP BY sexe")->fetchAll(PDO::FETCH_KEY_PAIR);
$tr = $db->query("SELECT SUM(TIMESTAMPDIFF(YEAR,date_naissance,CURDATE())<15) enf, SUM(TIMESTAMPDIFF(YEAR,date_naissance,CURDATE()) BETWEEN 15 AND 59) adu, SUM(TIMESTAMPDIFF(YEAR,date_naissance,CURDATE())>=60) sen FROM patients")->fetch();
$hosp = $db->query("SELECT COUNT(*) adm, COALESCE(AVG(DATEDIFF(COALESCE(date_sortie,NOW()),date_entree)),0) duree FROM hospitalisations WHERE date_entree >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)")->fetch();
$litsTot = $q1('SELECT COALESCE(SUM(nb_lits),0) FROM chambres WHERE actif=1'); $litsOcc = $q1("SELECT COUNT(*) FROM hospitalisations WHERE statut IN ('en_cours','sortie_proposee')");
$ca = $db->query("SELECT DATE(cree_le) j, SUM(montant) m FROM paiements WHERE cree_le >= DATE_SUB(CURDATE(), INTERVAL 29 DAY) GROUP BY DATE(cree_le)")->fetchAll(PDO::FETCH_KEY_PAIR);
$caJours = []; $caVals = []; for ($i = 29; $i >= 0; $i--) { $j = date('Y-m-d', strtotime("-$i days")); $caJours[] = date('d/m', strtotime($j)); $caVals[] = (int)($ca[$j] ?? 0); }
$exCat = $db->query("SELECT COALESCE(c.categorie,'autre') cat, COUNT(*) n FROM examens_prescrits e LEFT JOIN examens_catalogue c ON c.id=e.catalogue_id WHERE e.statut<>'annule' AND e.cree_le >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) GROUP BY cat")->fetchAll(PDO::FETCH_KEY_PAIR);
$vxTop = $db->query("SELECT v.nom, COUNT(*) n FROM vaccinations vc JOIN vaccins_catalogue v ON v.id=vc.vaccin_id WHERE vc.date_vaccin >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) GROUP BY v.id ORDER BY n DESC LIMIT 5")->fetchAll(PDO::FETCH_KEY_PAIR);
$topDg = $db->query("SELECT diagnostic d, COUNT(*) n FROM consultations WHERE diagnostic IS NOT NULL AND diagnostic<>'' AND cree_le >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) GROUP BY diagnostic ORDER BY n DESC LIMIT 5")->fetchAll(PDO::FETCH_KEY_PAIR);
?>
<h5 class="fw-bold mt-4 mb-2" style="color:var(--hc-blue-dark)"><i class="bi bi-hospital me-1"></i>Vue d'ensemble de la clinique — 30 derniers jours</h5>
<div class="row g-3 mb-3">
 <div class="col-6 col-lg-3"><div class="hc-card text-center"><div class="fs-3 fw-bold"><?= $nbNouveaux ?></div><small class="text-muted">nouveaux patients</small><div class="small mt-1">H <?= (int)($sexes['M'] ?? 0) ?> · F <?= (int)($sexes['F'] ?? 0) ?></div></div></div>
 <div class="col-6 col-lg-3"><div class="hc-card text-center"><div class="fs-3 fw-bold"><?= (int)$hosp['adm'] ?></div><small class="text-muted">admissions</small><div class="small mt-1">durée moy. <?= round((float)$hosp['duree'], 1) ?> j</div></div></div>
 <div class="col-6 col-lg-3"><div class="hc-card text-center"><div class="fs-3 fw-bold"><?= $litsTot ? round($litsOcc / $litsTot * 100) : 0 ?>%</div><small class="text-muted">occupation des lits</small><div class="small mt-1"><?= $litsOcc ?>/<?= $litsTot ?> lits</div></div></div>
 <div class="col-6 col-lg-3"><div class="hc-card text-center"><div class="fs-3 fw-bold"><?= money(array_sum($caVals)) ?></div><small class="text-muted">encaissé</small><div class="small mt-1">enfants <?= (int)$tr['enf'] ?> · adultes <?= (int)$tr['adu'] ?> · +60 ans <?= (int)$tr['sen'] ?></div></div></div>
</div>
<div class="row g-3 mb-3">
 <div class="col-lg-8"><div class="hc-card"><h6 class="fw-bold">Encaissements par jour</h6><canvas id="chart-ca" height="90"></canvas></div></div>
 <div class="col-lg-4"><div class="hc-card h-100"><h6 class="fw-bold">Examens prescrits</h6><?php foreach ($exCat as $k => $v): ?><div class="d-flex justify-content-between small border-bottom py-1"><span><?= sanitize(ucfirst($k)) ?></span><strong><?= $v ?></strong></div><?php endforeach; if (!$exCat) echo '<p class="text-muted small">Aucun.</p>'; ?>
 <h6 class="fw-bold mt-3">Vaccins administrés</h6><?php foreach ($vxTop as $k => $v): ?><div class="d-flex justify-content-between small border-bottom py-1"><span><?= sanitize($k) ?></span><strong><?= $v ?></strong></div><?php endforeach; if (!$vxTop) echo '<p class="text-muted small mb-0">Aucun.</p>'; ?>
 <h6 class="fw-bold mt-3">Diagnostics fréquents</h6><?php foreach ($topDg as $k => $v): ?><div class="d-flex justify-content-between small border-bottom py-1"><span><?= sanitize(mb_strimwidth($k, 0, 40, '…')) ?></span><strong><?= $v ?></strong></div><?php endforeach; if (!$topDg) echo '<p class="text-muted small mb-0">Aucun.</p>'; ?></div></div>
</div>

<script src="<?= APP_URL ?>/assets/vendor/chart.umd.js"></script>
<script>
new Chart(document.getElementById('chart-ca'),{type:'bar',data:{labels:<?= json_encode($caJours) ?>,datasets:[{label:'FCFA',data:<?= json_encode($caVals) ?>,backgroundColor:'#2E75B6'}]},options:{plugins:{legend:{display:false}},scales:{y:{beginAtZero:true}}}});
const cp = document.getElementById('chart-prevision');
if (cp) new Chart(cp.getContext('2d'), { type: 'line', data: { labels: <?= json_encode(array_map(fn($h) => $h . 'h', range(0,23))) ?>,
  datasets: [{ label: 'Patients attendus', data: <?= json_encode(array_values($prevision)) ?>, borderColor: '#d97706', backgroundColor: 'rgba(217,119,6,.15)', fill: true, tension: .35 }] },
  options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } } });
const ctx = document.getElementById('chart-affluence').getContext('2d');
new Chart(ctx, {
  type: 'bar',
  data: {
    labels: <?= json_encode(array_map(fn($h) => $h . 'h', range(0,23))) ?>,
    datasets: [{
      label: 'Patients enregistrés',
      data: <?= json_encode(array_values($heures)) ?>,
      backgroundColor: 'rgba(46,117,182,0.7)',
      borderColor: '#1A3A5C',
      borderWidth: 1,
      borderRadius: 4,
    }]
  },
  options: {
    responsive: true,
    plugins: { legend: { display: false } },
    scales: {
      y: { beginAtZero: true, ticks: { stepSize: 1 } },
      x: { grid: { display: false } }
    }
  }
});
</script>

<?php require_once INCLUDES_PATH . '/footer.php'; ?>
