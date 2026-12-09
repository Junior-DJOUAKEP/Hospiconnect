<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
requireAuth();
requireModule('facturation');
requirePerm('caisse.gerer');
$user = currentUser(); $db = getDB();
$id = (int)($_GET['id'] ?? 0);
$canPay = can('caisse.gerer');

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canPay && verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    $a = $_POST['action'] ?? '';
    $f = $db->prepare('SELECT * FROM factures WHERE id=?'); $f->execute([$id]); $f = $f->fetch();
    if ($f && $a === 'payer' && $f['statut'] !== 'annulee') {
        $reste = $f['total'] - $f['montant_paye'];
        $m = min((int)$_POST['montant'], $reste);
        $mode = array_key_exists($_POST['mode'] ?? '', ['especes'=>1,'orange_money'=>1,'mtn_momo'=>1,'carte'=>1,'autre'=>1]) ? $_POST['mode'] : 'especes';
        if ($m > 0) {
            $db->prepare('INSERT INTO paiements (facture_id,montant,mode,reference,recu_par) VALUES (?,?,?,?,?)')->execute([$id, $m, $mode, trim($_POST['reference'] ?? '') ?: null, $user['id']]);
            $nouveau = $f['montant_paye'] + $m;
            $db->prepare('UPDATE factures SET montant_paye=?, statut=? WHERE id=?')->execute([$nouveau, $nouveau >= $f['total'] ? 'payee' : 'partielle', $id]);
            auditLog('PAIEMENT', $id, 'factures', ['montant' => $m, 'mode' => $mode]);
            onFacturePayee($id);
            $msg = 'Paiement de ' . money($m) . ' enregistré.';
        }
    } elseif ($f && $a === 'ligne' && $f['statut'] !== 'annulee' && $f['statut'] !== 'payee' && trim($_POST['libelle'] ?? '') !== '') {
        ajouterLigneFacture($id, trim($_POST['libelle']), max(1,(int)($_POST['qte'] ?? 1)), max(0,(int)($_POST['pu'] ?? 0)));
        auditLog('LIGNE_FACTURE', $id, 'factures'); $msg = 'Ligne ajoutée.';
    } elseif ($f && $a === 'annuler' && $f['montant_paye'] == 0) {
        $db->prepare("UPDATE factures SET statut='annulee' WHERE id=?")->execute([$id]);
        auditLog('ANNULATION_FACTURE', $id, 'factures');
    }
}
$st = $db->prepare('SELECT f.*, p.nom, p.prenom, p.ipp, p.telephone FROM factures f JOIN patients p ON p.id=f.patient_id WHERE f.id=?'); $st->execute([$id]); $f = $st->fetch();
if (!$f) redirect(homeForRole($user['role']));
$lignes = $db->prepare('SELECT * FROM facture_lignes WHERE facture_id=?'); $lignes->execute([$id]); $lignes = $lignes->fetchAll();
$pays = $db->prepare('SELECT pa.*, u.nom_complet FROM paiements pa LEFT JOIN users u ON u.id=pa.recu_par WHERE facture_id=? ORDER BY pa.cree_le'); $pays->execute([$id]); $pays = $pays->fetchAll();
$reste = $f['total'] - $f['montant_paye'];
$modeLbl = ['especes'=>'Espèces','orange_money'=>'Orange Money','mtn_momo'=>'MTN MoMo','carte'=>'Carte','autre'=>'Autre'];
$csrf = generateCsrfToken();
$pageTitle = 'Facture ' . $f['numero'];
require_once INCLUDES_PATH . '/header.php';
?>
<style>@media print{.hc-navbar,.noprint{display:none!important}}</style>
<?php if ($msg): ?><div class="alert alert-success noprint"><?= sanitize($msg) ?></div><?php endif; ?>
<div class="row g-3">
  <div class="col-lg-7"><div class="hc-card">
    <div class="d-flex justify-content-between"><div><h4 class="fw-bold mb-0"><?= APP_ETABLISSEMENT ?></h4><small class="text-muted">Facture / Reçu</small></div><div class="text-end"><strong><?= sanitize($f['numero']) ?></strong><br><small><?= date('d/m/Y H:i', strtotime($f['cree_le'])) ?></small><br><?= statutFactureBadge($f['statut']) ?></div></div>
    <hr><div><strong><?= sanitize($f['nom'] . ' ' . $f['prenom']) ?></strong> <small class="text-muted">· IPP <?= sanitize($f['ipp']) ?></small></div>
    <table class="table table-sm mt-3"><thead><tr><th>Désignation</th><th class="text-end">Qté</th><th class="text-end">PU</th><th class="text-end">Total</th></tr></thead><tbody>
    <?php foreach ($lignes as $l): ?><tr><td><?= sanitize($l['libelle']) ?></td><td class="text-end"><?= $l['quantite'] ?></td><td class="text-end"><?= money($l['prix_unitaire']) ?></td><td class="text-end"><?= money($l['quantite'] * $l['prix_unitaire']) ?></td></tr><?php endforeach; ?></tbody>
    <tfoot><tr><th colspan="3" class="text-end">TOTAL</th><th class="text-end"><?= money($f['total']) ?></th></tr><tr><td colspan="3" class="text-end">Payé</td><td class="text-end"><?= money($f['montant_paye']) ?></td></tr><tr><th colspan="3" class="text-end">Reste</th><th class="text-end text-danger"><?= money($reste) ?></th></tr></tfoot></table>
    <?php if ($pays): ?><div class="small"><strong>Paiements :</strong><?php foreach ($pays as $pa): ?><div><?= date('d/m H:i', strtotime($pa['cree_le'])) ?> — <?= money($pa['montant']) ?> (<?= $modeLbl[$pa['mode']] ?><?= $pa['reference'] ? ' · réf. ' . sanitize($pa['reference']) : '' ?>) · <?= sanitize($pa['nom_complet'] ?? '') ?></div><?php endforeach; ?></div><?php endif; ?>
    <a class="btn btn-outline-secondary btn-sm mt-3 noprint" target="_blank" href="<?= APP_URL ?>/modules/documents/print.php?type=facture&id=<?= $id ?>"><i class="bi bi-printer me-1"></i>Imprimer la facture (A4)</a>
  </div></div>
  <?php if ($canPay && $reste > 0 && $f['statut'] !== 'annulee'): ?>
  <div class="col-lg-5 noprint"><div class="hc-card"><div class="hc-card-header"><div class="icon"><i class="bi bi-cash-coin"></i></div><h5>Encaisser</h5></div>
    <form method="POST"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="payer">
      <label class="form-label">Montant</label><input type="number" class="form-control mb-2" name="montant" value="<?= $reste ?>" min="1" max="<?= $reste ?>" required>
      <label class="form-label">Mode de paiement</label>
      <div class="btn-group w-100 mb-2 flex-wrap"><?php foreach ($modeLbl as $k => $l): ?><input type="radio" class="btn-check" name="mode" id="m-<?= $k ?>" value="<?= $k ?>" <?= $k === 'especes' ? 'checked' : '' ?>><label class="btn btn-outline-primary btn-sm" for="m-<?= $k ?>"><?= $l ?></label><?php endforeach; ?></div>
      <input class="form-control mb-3" name="reference" placeholder="Référence transaction (Mobile Money)">
      <button class="btn btn-success w-100 btn-lg">Valider l'encaissement</button></form>
    <form method="POST" class="mt-3 border-top pt-2"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="ligne"><div class="small fw-semibold mb-1">Ajouter une ligne</div><div class="row g-1"><div class="col-12"><input class="form-control form-control-sm" name="libelle" placeholder="Désignation" required></div><div class="col-4"><input type="number" min="1" class="form-control form-control-sm" name="qte" value="1"></div><div class="col-5"><input type="number" min="0" class="form-control form-control-sm" name="pu" placeholder="Prix unitaire" required></div><div class="col-3"><button class="btn btn-sm btn-outline-primary w-100">+</button></div></div></form>
    <?php if ($f['montant_paye'] == 0): ?><form method="POST" class="mt-2" onsubmit="return confirm('Annuler cette facture ?')"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="annuler"><button class="btn btn-outline-danger btn-sm w-100">Annuler la facture</button></form><?php endif; ?>
  </div></div>
  <?php endif; ?>
</div>
<?php require_once INCLUDES_PATH . '/footer.php'; ?>
