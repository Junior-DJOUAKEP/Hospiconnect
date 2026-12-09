<?php
/**
 * HospiConnect v3.0 — Rôles et matrice de permissions
 * Administrateur et Super administrateur ont TOUS les droits (non modifiables).
 */

const HC_ROLES = [
    'superadmin'   => 'Super administrateur',
    'admin'        => 'Administrateur',
    'medecin_chef' => 'Médecin chef',
    'medecin'      => 'Médecin',
    'infirmier'    => 'Infirmier(ère)',
    'secretaire'   => 'Secrétaire',
];
const HC_ROLE_COLORS = ['superadmin'=>'danger','admin'=>'primary','medecin_chef'=>'success','medecin'=>'success','infirmier'=>'warning','secretaire'=>'info'];

/** Catalogue : clé => [groupe, libellé] */
function permCatalog(): array {
    return [
        'accueil.gerer'        => ['Accueil', "Accueil : file d'attente, tickets, enregistrement"],
        'patients.creer'       => ['Accueil', 'Créer un patient'],
        'patients.modifier'    => ['Accueil', "Modifier l'identité d'un patient"],
        'rdv.gerer'            => ['Accueil', 'Gérer les rendez-vous'],
        'dossier.voir'         => ['Dossier patient', 'Consulter les dossiers'],
        'dossier.completer'    => ['Dossier patient', 'Ajouter antécédents, allergies, notes'],
        'constantes.saisir'    => ['Dossier patient', 'Saisir les constantes / triage'],
        'documents.imprimer'   => ['Dossier patient', 'Imprimer les documents (résumé, certificats, convocations…)'],
        'file.appeler'         => ['Médical', "Appeler / clôturer les patients de la file"],
        'consultation.faire'   => ['Médical', 'Faire une consultation, ordonnance, décider une hospitalisation'],
        'certificat.valider'   => ['Médical', 'Établir / valider les certificats médicaux'],
        'caisse.gerer'         => ['Caisse', 'Caisse : factures, encaissements, impression'],
        'hospit.voir'          => ['Hospitalisation', 'Voir les hospitalisations'],
        'hospit.admettre'      => ['Hospitalisation', 'Admettre un patient (chambre, lit, acompte)'],
        'hospit.soigner'       => ['Hospitalisation', 'Saisir soins, traitements et observations'],
        'hospit.sortie_proposer' => ['Hospitalisation', 'Proposer la sortie (décision médicale)'],
        'hospit.sortie_valider'  => ['Hospitalisation', 'Valider la sortie (après quitus caisse)'],
        'examens.voir'         => ['Examens', 'Voir les examens'],
        'examens.prescrire'    => ['Examens', 'Prescrire des examens'],
        'examens.preleve'      => ['Examens', 'Enregistrer les prélèvements / réalisations'],
        'examens.resultat'     => ['Examens', 'Saisir les résultats'],
        'examens.valider'      => ['Examens', 'Valider les résultats (médecin)'],
        'vaccins.voir'         => ['Vaccins', 'Voir les carnets de vaccination'],
        'vaccins.administrer'  => ['Vaccins', 'Enregistrer une vaccination'],
        'pharmacie.gerer'      => ['Pharmacie', 'Gérer le stock de la pharmacie'],
        'stats.voir'           => ['Pilotage', 'Voir statistiques et tableaux de bord'],
        'finances.voir'        => ['Pilotage', 'Voir le rapport financier'],
        'tarifs.gerer'         => ['Pilotage', 'Gérer les tarifs'],
    ];
}

function isAdminRole(?string $role = null): bool {
    $role = $role ?? ($_SESSION['role'] ?? '');
    return in_array($role, ['admin', 'superadmin'], true);
}

/** Droits du rôle courant (administrateurs : tout) */
function can(string $perm): bool {
    $role = $_SESSION['role'] ?? '';
    if (isAdminRole($role)) return true;
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            $st = getDB()->prepare('SELECT perm FROM permissions WHERE role=?');
            $st->execute([$role]);
            $cache = array_flip($st->fetchAll(PDO::FETCH_COLUMN));
        } catch (Throwable $e) {}
    }
    return isset($cache[$perm]);
}

function canAny(array $perms): bool { foreach ($perms as $p) if (can($p)) return true; return false; }

function requirePerm(string ...$perms): void {
    if (!isLoggedIn()) redirect(APP_URL . '/index.php');
    enforcePasswordChange();
    if (!canAny($perms)) redirect(APP_URL . '/index.php?error=acces_refuse');
}

function requireModule(string $module): void {
    if (!moduleActif($module)) redirect(APP_URL . '/index.php?error=module_desactive');
}

function roleLabel(string $r): string { return HC_ROLES[$r] ?? $r; }
function roleBadge(string $r): string {
    return '<span class="badge bg-' . (HC_ROLE_COLORS[$r] ?? 'secondary') . '">' . htmlspecialchars(roleLabel($r)) . '</span>';
}

/** Rôles modifiables dans la matrice par l'utilisateur courant */
function editableRoles(): array {
    if (isAdminRole()) return ['medecin_chef', 'medecin', 'infirmier', 'secretaire'];
    if (($_SESSION['role'] ?? '') === 'medecin_chef') return ['medecin', 'infirmier'];
    return [];
}

/** Permissions par défaut d'un rôle (utilisé par « Rétablir les valeurs par défaut ») */
function defaultPerms(string $role): array {
    $med = ['dossier.voir','dossier.completer','constantes.saisir','file.appeler','consultation.faire','certificat.valider','documents.imprimer','hospit.voir','hospit.soigner','hospit.sortie_proposer','examens.voir','examens.prescrire','examens.valider','vaccins.voir','rdv.gerer'];
    return match ($role) {
        'secretaire'   => ['accueil.gerer','patients.creer','patients.modifier','dossier.voir','documents.imprimer','caisse.gerer','hospit.voir','hospit.admettre','hospit.sortie_valider','examens.voir','vaccins.voir','rdv.gerer'],
        'infirmier'    => ['dossier.voir','dossier.completer','constantes.saisir','hospit.voir','hospit.soigner','examens.voir','examens.preleve','examens.resultat','vaccins.voir','vaccins.administrer'],
        'medecin'      => $med,
        'medecin_chef' => array_merge($med, ['examens.resultat','stats.voir','patients.modifier']),
        default        => [],
    };
}

/** Gestion des comptes : qui peut faire quoi sur quel compte */
function canManageUser(array $target, string $action): bool {
    $me = $_SESSION['role'] ?? '';
    $tr = $target['role'];
    if ($me === 'superadmin') return !($action === 'delete' && $target['id'] == ($_SESSION['user_id'] ?? 0));
    if ($me === 'admin') {
        if ($tr === 'superadmin') return false;
        return !($action === 'delete' && $target['id'] == ($_SESSION['user_id'] ?? 0));
    }
    if ($me === 'medecin_chef') {
        if ($action === 'reset') return in_array($tr, ['medecin', 'infirmier', 'secretaire'], true);
        if ($action === 'edit' || $action === 'toggle') return in_array($tr, ['medecin', 'infirmier'], true);
        return false; // ni création ni suppression
    }
    return false;
}
