<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
requireAuth(); requireModule('hospitalisation'); requirePerm('hospit.admettre');
$db = getDB(); $user = currentUser(); $err = '';
$hid = (int)($_GET['id'] ?? 0); $h = null;
if ($hid) { $s = $db->prepare("SELECT * FROM hospitalisations WHERE id=? AND statut='demandee'"); $s->execute([$hid]); $h = $s->fetch(); if (!$h) redirect(APP_URL . '/modules/hospit/index.php'); $pid = (int)$h['patient_id']; }
else $pid = (int)($_GET['patient_id'] ?? 0);
$s = $db->prepare('SELECT * FROM patients WHERE id=?'); $s->execute([$pid]); $p = $s->fetch(); if (!$p) redirect(APP_URL . '/modules/hospit/index.php');
$dejà = $db->prepare("SELECT id FROM hospitalisations WHERE patient_id=? AND statut IN ('en_cours','sortie_proposee')"); $dejà->execute([$pid]); if ($x = $dejà->fetchColumn()) redirect(APP_URL . '/modules/hospit/sejour.php?id=' . $x);
$rooms = $db->query("SELECT c.*, cc.nom cat, cc.prix_nuit, (SELECT COUNT(*) FROM hospitalisations h WHERE h.chambre_id=c.id AND h.statut IN ('en_cours','sortie_proposee')) occ FROM chambres c JOIN categories_chambre cc ON cc.id=c.categorie_id WHERE c.actif=1 AND cc.actif=1 ORDER BY c.numero")->fetchAll();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) $err = 'Erreur de sécurité.';
    else {
        $cid = (int)$_POST['chambre_id']; $room = null; foreach ($rooms as $r) if ($r['id'] == $cid) $room = $r;
        if (($_POST['action'] ?? '') === 'annuler' && $h) { $db->prepare("UPDATE hospitalisations SET statut='annulee' WHERE id=?")->execute([$hid]); auditLog('HOSPIT_ANNULEE', $hid, 'hospitalisations'); redirect(APP_URL . '/modules/hospit/index.php'); }
        elseif (!$room) $err = 'Choisissez une chambre.';
        elseif ($room['occ'] >= $room['nb_lits']) $err = 'Cette chambre est complète.';
        elseif (empty($_POST['consentement'])) $err = "Le consentement du patient (ou de son tuteur) est obligatoire.";
        else {
            $lit = max(1, min((int)$room['nb_lits'], (int)$_POST['lit']));
            $motif = trim($_POST['motif'] ?? ''); $dg = trim($_POST['diagnostic'] ?? '');
            if ($h) { $db->prepare("UPDATE hospitalisations SET chambre_id=?,lit=?,motif=?,diagnostic_entree=?,consentement=1,date_entree=NOW(),statut='en_cours',admis_par=? WHERE id=?")->execute([$cid, $lit, $motif, $dg, $user['id'], $hid]); }
            else { $db->prepare("INSERT INTO hospitalisations (patient_id,chambre_id,lit,motif,diagnostic_entree,consentement,date_entree,statut,admis_par) VALUES (?,?,?,?,?,1,NOW(),'en_cours',?)")->execute([$pid, $cid, $lit, $motif, $dg, $user['id']]); $hid = (int)$db->lastInsertId(); }
            $s = $db->prepare('SELECT * FROM hospitalisations WHERE id=?'); $s->execute([$hid]); $hh = $s->fetch();
            majLigneChambre($hh); // 1re nuit facturée
            $ac = max(0, (int)($_POST['acompte'] ?? 0));
            if ($ac > 0 && can('caisse.gerer')) enregistrerPaiement(factureSejour($hid, $pid), $ac, $_POST['mode'] ?? 'especes', trim($_POST['reference'] ?? '') ?: null);
            auditLog('ADMISSION', $hid, 'hospitalisations', ['chambre' => $room['numero']]);
            redirect(APP_URL . '/modules/hospit/sejour.php?id=' . $hid . '&admis=1');
        }
    }
}
$csrf = generateCsrfToken(); $pageTitle = 'Admission'; require_once INCLUDES_PATH . '/header.php';
?>
<div class="d-flex align-items-center gap-2 mb-3"><a href="index.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left"></i></a><h4 class="mb-0 fw-bold" style="color:var(--hc-blue-dark)"><i class="bi bi-box-arrow-in-right me-2"></i>Admission : <?= sanitize($p['nom'] . ' ' . $p['prenom']) ?></h4></div>
<?php if ($err): ?><div class="alert alert-danger"><?= sanitize($err) ?></div><?php endif; ?>
<?php if (!$rooms): ?><div class="alert alert-warning">Aucune chambre configurée. Un administrateur doit les créer (menu Gestion → Chambres).</div><?php endif; ?>
<form method="POST" class="hc-card"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><div class="row g-3">
<div class="col-md-6"><label class="form-label fw-semibold">Chambre *</label><select class="form-select" name="chambre_id" required><option value="">— Choisir —</option>
<?php foreach ($rooms as $r): $full = $r['occ'] >= $r['nb_lits']; ?><option value="<?= $r['id'] ?>" <?= $full ? 'disabled' : '' ?>>N° <?= sanitize($r['numero']) ?> — <?= sanitize($r['cat']) ?> — <?= money($r['prix_nuit']) ?>/nuit — <?= $r['nb_lits'] - $r['occ'] ?> lit(s) libre(s)</option><?php endforeach; ?></select></div>
<div class="col-md-2"><label class="form-label fw-semibold">Lit n°</label><input type="number" min="1" class="form-control" name="lit" value="1"></div>
<div class="col-md-12"><label class="form-label fw-semibold">Motif d'hospitalisation</label><input class="form-control" name="motif" value="<?= sanitize($h['motif'] ?? '') ?>"></div>
<div class="col-12"><label class="form-label fw-semibold">Diagnostic d'entrée</label><textarea class="form-control" name="diagnostic" rows="2"><?= sanitize($h['diagnostic_entree'] ?? '') ?></textarea></div>
<?php if (can('caisse.gerer')): ?><div class="col-md-4"><label class="form-label fw-semibold">Acompte versé (optionnel)</label><input type="number" min="0" class="form-control" name="acompte" value="0"></div>
<div class="col-md-4"><label class="form-label fw-semibold">Mode</label><select class="form-select" name="mode"><option value="especes">Espèces</option><option value="orange_money">Orange Money</option><option value="mtn_momo">MTN MoMo</option><option value="carte">Carte</option></select></div>
<div class="col-md-4"><label class="form-label fw-semibold">Référence</label><input class="form-control" name="reference"></div><?php endif; ?>
<div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="consentement" id="cs" value="1"><label class="form-check-label" for="cs">Le patient (ou son tuteur<?= $p['tuteur_nom'] ? ' : ' . sanitize($p['tuteur_nom']) : '' ?>) a donné son consentement à l'hospitalisation. *</label></div></div>
<div class="col-12 d-flex gap-2"><button class="btn btn-hc-primary" <?= $rooms ? '' : 'disabled' ?>><i class="bi bi-check2-circle me-1"></i>Admettre le patient</button>
<?php if ($h): ?><button class="btn btn-outline-danger" name="action" value="annuler" formnovalidate onclick="return confirm('Annuler cette demande d\'hospitalisation ?')">Annuler la demande</button><?php endif; ?></div></div></form>
<?php require_once INCLUDES_PATH . '/footer.php'; ?>
