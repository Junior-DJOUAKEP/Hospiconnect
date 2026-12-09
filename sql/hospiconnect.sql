-- ============================================================
-- HospiConnect v3.0 — Gestion de clinique
-- Installation NEUVE : base vide, un seul compte (admin / admin)
-- ============================================================
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS hospiconnect CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE hospiconnect;

CREATE TABLE services (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nom_service VARCHAR(100) NOT NULL,
  code_prefixe VARCHAR(10) NOT NULL UNIQUE,
  salle_defaut VARCHAR(50) DEFAULT NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1,
  cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  login VARCHAR(50) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  role ENUM('superadmin','admin','medecin_chef','medecin','infirmier','secretaire') NOT NULL,
  nom_complet VARCHAR(150) NOT NULL DEFAULT '',
  email VARCHAR(255) DEFAULT NULL,
  service_id INT DEFAULT NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1,
  must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  tentatives_echec INT NOT NULL DEFAULT 0,
  bloque_jusqu DATETIME DEFAULT NULL,
  reset_token VARCHAR(64) DEFAULT NULL,
  reset_token_expire DATETIME DEFAULT NULL,
  derniere_connexion DATETIME DEFAULT NULL,
  cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE permissions (
  role VARCHAR(20) NOT NULL,
  perm VARCHAR(40) NOT NULL,
  PRIMARY KEY (role, perm)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE parametres (
  cle VARCHAR(50) PRIMARY KEY,
  valeur TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE patients (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ipp VARCHAR(50) NOT NULL UNIQUE,
  nom VARCHAR(100) NOT NULL,
  prenom VARCHAR(100) NOT NULL,
  sexe ENUM('M','F') DEFAULT NULL,
  email VARCHAR(255) DEFAULT NULL,
  date_naissance DATE NOT NULL,
  telephone VARCHAR(30) DEFAULT NULL,
  adresse VARCHAR(255) DEFAULT NULL,
  profession VARCHAR(100) DEFAULT NULL,
  groupe_sanguin VARCHAR(5) DEFAULT NULL,
  urgence_nom VARCHAR(120) DEFAULT NULL,
  urgence_tel VARCHAR(30) DEFAULT NULL,
  tuteur_nom VARCHAR(120) DEFAULT NULL,
  tuteur_tel VARCHAR(30) DEFAULT NULL,
  cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  modifie_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_patients_nom (nom, prenom)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE tickets (
  id INT AUTO_INCREMENT PRIMARY KEY,
  patient_id INT NOT NULL,
  service_id INT NOT NULL,
  medecin_id INT DEFAULT NULL,
  secretaire_id INT DEFAULT NULL,
  numero_ticket VARCHAR(20) NOT NULL,
  salle_appelee VARCHAR(50) DEFAULT NULL,
  niveau_priorite ENUM('standard','prioritaire','urgence') NOT NULL DEFAULT 'standard',
  statut_ticket ENUM('en_attente','appele','reappele','absent','termine') NOT NULL DEFAULT 'en_attente',
  statut_examen ENUM('aucun','en_cours','pret') NOT NULL DEFAULT 'aucun',
  motif_visite VARCHAR(255) DEFAULT NULL,
  observation TEXT DEFAULT NULL,
  nb_rappels INT NOT NULL DEFAULT 0,
  token_suivi VARCHAR(32) DEFAULT NULL,
  notifie_bientot TINYINT(1) NOT NULL DEFAULT 0,
  cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  appele_le DATETIME DEFAULT NULL,
  termine_le DATETIME DEFAULT NULL,
  INDEX idx_tickets_service_statut (service_id, statut_ticket),
  INDEX idx_tickets_patient (patient_id),
  INDEX idx_tickets_date (cree_le),
  FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
  FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE,
  FOREIGN KEY (medecin_id) REFERENCES users(id) ON DELETE SET NULL,
  FOREIGN KEY (secretaire_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE email_logs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ticket_id INT DEFAULT NULL,
  patient_id INT DEFAULT NULL,
  type_email VARCHAR(30) NOT NULL DEFAULT 'autre',
  destinataire VARCHAR(255) NOT NULL,
  statut ENUM('envoye','echec') NOT NULL DEFAULT 'echec',
  tentatives INT NOT NULL DEFAULT 1,
  envoye_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE sms_logs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  patient_id INT DEFAULT NULL, ticket_id INT DEFAULT NULL,
  telephone VARCHAR(30) NOT NULL, message VARCHAR(500) NOT NULL,
  type VARCHAR(30) DEFAULT 'autre',
  statut ENUM('envoye','echec','simule') NOT NULL DEFAULT 'simule',
  cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE audit_logs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT DEFAULT NULL,
  action VARCHAR(100) NOT NULL,
  table_cible VARCHAR(50) DEFAULT NULL,
  entite_id INT DEFAULT NULL,
  details TEXT DEFAULT NULL,
  ip_address VARCHAR(45) DEFAULT NULL,
  cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_audit_user (user_id), INDEX idx_audit_action (action), INDEX idx_audit_date (cree_le),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─── Hospitalisation ─────────────────────────────────────────
CREATE TABLE categories_chambre (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nom VARCHAR(80) NOT NULL,
  prix_nuit INT NOT NULL DEFAULT 0,
  actif TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE chambres (
  id INT AUTO_INCREMENT PRIMARY KEY,
  numero VARCHAR(20) NOT NULL UNIQUE,
  categorie_id INT NOT NULL,
  nb_lits TINYINT NOT NULL DEFAULT 1,
  actif TINYINT(1) NOT NULL DEFAULT 1,
  FOREIGN KEY (categorie_id) REFERENCES categories_chambre(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE consultations (
  id INT AUTO_INCREMENT PRIMARY KEY,
  patient_id INT NOT NULL, ticket_id INT DEFAULT NULL, medecin_id INT DEFAULT NULL, service_id INT DEFAULT NULL,
  motif VARCHAR(255) DEFAULT NULL, anamnese TEXT DEFAULT NULL, examen_clinique TEXT DEFAULT NULL,
  diagnostic TEXT DEFAULT NULL, conduite TEXT DEFAULT NULL,
  cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  modifie_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX (patient_id), INDEX (ticket_id),
  FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
  FOREIGN KEY (medecin_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE hospitalisations (
  id INT AUTO_INCREMENT PRIMARY KEY,
  patient_id INT NOT NULL,
  consultation_id INT DEFAULT NULL,
  medecin_id INT DEFAULT NULL,
  chambre_id INT DEFAULT NULL,
  lit TINYINT DEFAULT 1,
  motif VARCHAR(255) DEFAULT NULL,
  diagnostic_entree TEXT DEFAULT NULL,
  consentement TINYINT(1) NOT NULL DEFAULT 0,
  date_entree DATETIME DEFAULT NULL,
  date_sortie DATETIME DEFAULT NULL,
  statut ENUM('demandee','en_cours','sortie_proposee','sortie_validee','annulee') NOT NULL DEFAULT 'demandee',
  type_sortie ENUM('guerison','amelioration','transfert','contre_avis','deces') DEFAULT NULL,
  bilan_sortie TEXT DEFAULT NULL,
  consignes TEXT DEFAULT NULL,
  repos_jours INT NOT NULL DEFAULT 0,
  destination VARCHAR(150) DEFAULT NULL,
  derogation VARCHAR(255) DEFAULT NULL,
  admis_par INT DEFAULT NULL,
  sortie_proposee_par INT DEFAULT NULL,
  sortie_validee_par INT DEFAULT NULL,
  cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (patient_id), INDEX (statut),
  FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
  FOREIGN KEY (chambre_id) REFERENCES chambres(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE soins_hospit (
  id INT AUTO_INCREMENT PRIMARY KEY,
  hospit_id INT NOT NULL,
  type ENUM('soin','traitement','visite_medecin','observation') NOT NULL DEFAULT 'soin',
  contenu TEXT NOT NULL,
  auteur_id INT DEFAULT NULL,
  cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (hospit_id),
  FOREIGN KEY (hospit_id) REFERENCES hospitalisations(id) ON DELETE CASCADE,
  FOREIGN KEY (auteur_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE constantes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  patient_id INT NOT NULL, ticket_id INT DEFAULT NULL, hospit_id INT DEFAULT NULL, saisi_par INT DEFAULT NULL,
  tension_sys SMALLINT DEFAULT NULL, tension_dia SMALLINT DEFAULT NULL, temperature DECIMAL(4,1) DEFAULT NULL,
  pouls SMALLINT DEFAULT NULL, spo2 SMALLINT DEFAULT NULL, freq_resp SMALLINT DEFAULT NULL,
  poids DECIMAL(5,1) DEFAULT NULL, taille SMALLINT DEFAULT NULL, glycemie DECIMAL(5,2) DEFAULT NULL,
  remarque VARCHAR(255) DEFAULT NULL,
  priorite_suggeree ENUM('standard','prioritaire','urgence') DEFAULT 'standard',
  cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (patient_id), INDEX (ticket_id), INDEX (hospit_id),
  FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
  FOREIGN KEY (saisi_par) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE antecedents (
  id INT AUTO_INCREMENT PRIMARY KEY,
  patient_id INT NOT NULL,
  type ENUM('medical','chirurgical','familial','allergie','traitement','autre') NOT NULL DEFAULT 'medical',
  libelle VARCHAR(200) NOT NULL, details TEXT DEFAULT NULL,
  gravite ENUM('legere','moderee','severe') DEFAULT NULL, date_debut VARCHAR(20) DEFAULT NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1, ajoute_par INT DEFAULT NULL,
  cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (patient_id),
  FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
  FOREIGN KEY (ajoute_par) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE ordonnances (
  id INT AUTO_INCREMENT PRIMARY KEY,
  consultation_id INT DEFAULT NULL, hospit_id INT DEFAULT NULL, patient_id INT NOT NULL, medecin_id INT DEFAULT NULL,
  remarque VARCHAR(255) DEFAULT NULL,
  cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (patient_id),
  FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
  FOREIGN KEY (medecin_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE ordonnance_lignes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ordonnance_id INT NOT NULL, medicament VARCHAR(200) NOT NULL,
  posologie VARCHAR(200) DEFAULT NULL, duree VARCHAR(100) DEFAULT NULL,
  FOREIGN KEY (ordonnance_id) REFERENCES ordonnances(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE notes_dossier (
  id INT AUTO_INCREMENT PRIMARY KEY,
  patient_id INT NOT NULL, auteur_id INT DEFAULT NULL,
  categorie ENUM('administratif','soin','laboratoire','suivi','autre') NOT NULL DEFAULT 'autre',
  contenu TEXT NOT NULL,
  cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (patient_id),
  FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
  FOREIGN KEY (auteur_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE certificats (
  id INT AUTO_INCREMENT PRIMARY KEY,
  type ENUM('consultation','hospitalisation') NOT NULL DEFAULT 'consultation',
  patient_id INT NOT NULL, consultation_id INT DEFAULT NULL, hospit_id INT DEFAULT NULL,
  constat TEXT DEFAULT NULL,
  repos_jours INT NOT NULL DEFAULT 0,
  date_debut_repos DATE DEFAULT NULL,
  medecin_id INT DEFAULT NULL,
  cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (patient_id),
  FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE documents_emis (
  id INT AUTO_INCREMENT PRIMARY KEY,
  numero VARCHAR(30) DEFAULT NULL UNIQUE,
  type VARCHAR(20) NOT NULL,
  ref_id INT NOT NULL DEFAULT 0,
  patient_id INT DEFAULT NULL,
  code_verif VARCHAR(12) NOT NULL,
  emis_par INT DEFAULT NULL,
  emis_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  nb_impressions INT NOT NULL DEFAULT 1,
  derniere_impression DATETIME DEFAULT NULL,
  INDEX (type, ref_id), INDEX (patient_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─── Examens ─────────────────────────────────────────────────
CREATE TABLE examens_catalogue (
  id INT AUTO_INCREMENT PRIMARY KEY,
  libelle VARCHAR(150) NOT NULL,
  categorie ENUM('laboratoire','imagerie','autre') NOT NULL DEFAULT 'laboratoire',
  prix INT NOT NULL DEFAULT 0,
  actif TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE examens_prescrits (
  id INT AUTO_INCREMENT PRIMARY KEY,
  lot VARCHAR(20) NOT NULL,
  patient_id INT NOT NULL, consultation_id INT DEFAULT NULL, hospit_id INT DEFAULT NULL,
  prescripteur_id INT DEFAULT NULL, catalogue_id INT DEFAULT NULL,
  libelle VARCHAR(150) NOT NULL, prix INT NOT NULL DEFAULT 0,
  statut ENUM('prescrit','paye','preleve','resultat','valide','annule') NOT NULL DEFAULT 'prescrit',
  facture_id INT DEFAULT NULL,
  resultat TEXT DEFAULT NULL, saisi_par INT DEFAULT NULL, valide_par INT DEFAULT NULL,
  notifie TINYINT(1) NOT NULL DEFAULT 0,
  cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  maj_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX (patient_id), INDEX (statut), INDEX (lot),
  FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─── Vaccins ─────────────────────────────────────────────────
CREATE TABLE vaccins_catalogue (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nom VARCHAR(120) NOT NULL, nb_doses TINYINT NOT NULL DEFAULT 1,
  intervalle_jours INT NOT NULL DEFAULT 0, prix INT NOT NULL DEFAULT 0,
  actif TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE vaccinations (
  id INT AUTO_INCREMENT PRIMARY KEY,
  patient_id INT NOT NULL, vaccin_id INT NOT NULL, dose_num TINYINT NOT NULL DEFAULT 1,
  date_vaccin DATE NOT NULL, lot VARCHAR(40) DEFAULT NULL, injecteur_id INT DEFAULT NULL,
  prochaine_dose DATE DEFAULT NULL, rappel_envoye TINYINT(1) NOT NULL DEFAULT 0,
  facture_id INT DEFAULT NULL,
  cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (patient_id), INDEX (prochaine_dose),
  FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
  FOREIGN KEY (vaccin_id) REFERENCES vaccins_catalogue(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─── Caisse ──────────────────────────────────────────────────
CREATE TABLE tarifs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  libelle VARCHAR(150) NOT NULL, prix INT NOT NULL DEFAULT 0,
  service_id INT DEFAULT NULL, actif TINYINT(1) NOT NULL DEFAULT 1,
  FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE factures (
  id INT AUTO_INCREMENT PRIMARY KEY,
  numero VARCHAR(30) NOT NULL UNIQUE,
  patient_id INT NOT NULL, ticket_id INT DEFAULT NULL, hospit_id INT DEFAULT NULL,
  service_id INT DEFAULT NULL, medecin_id INT DEFAULT NULL,
  total INT NOT NULL DEFAULT 0, montant_paye INT NOT NULL DEFAULT 0,
  statut ENUM('impayee','partielle','payee','annulee') NOT NULL DEFAULT 'impayee',
  cree_par INT DEFAULT NULL,
  cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (patient_id), INDEX (statut), INDEX (hospit_id),
  FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE facture_lignes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  facture_id INT NOT NULL, libelle VARCHAR(150) NOT NULL,
  quantite INT NOT NULL DEFAULT 1, prix_unitaire INT NOT NULL DEFAULT 0,
  FOREIGN KEY (facture_id) REFERENCES factures(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE paiements (
  id INT AUTO_INCREMENT PRIMARY KEY,
  facture_id INT NOT NULL, montant INT NOT NULL,
  mode ENUM('especes','orange_money','mtn_momo','carte','autre') NOT NULL DEFAULT 'especes',
  reference VARCHAR(80) DEFAULT NULL, recu_par INT DEFAULT NULL,
  cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (facture_id) REFERENCES factures(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─── Rendez-vous, satisfaction, pharmacie ────────────────────
CREATE TABLE rendez_vous (
  id INT AUTO_INCREMENT PRIMARY KEY,
  patient_id INT DEFAULT NULL, nom_demande VARCHAR(150) DEFAULT NULL, tel_demande VARCHAR(30) DEFAULT NULL,
  service_id INT DEFAULT NULL, medecin_id INT DEFAULT NULL,
  date_rdv DATETIME NOT NULL, motif VARCHAR(255) DEFAULT NULL,
  statut ENUM('demande','prevu','confirme','venu','annule','manque') NOT NULL DEFAULT 'prevu',
  source ENUM('interne','en_ligne') NOT NULL DEFAULT 'interne',
  rappel_envoye TINYINT(1) NOT NULL DEFAULT 0,
  cree_par INT DEFAULT NULL,
  cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (date_rdv), INDEX (statut)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE satisfaction (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ticket_id INT NOT NULL UNIQUE, note TINYINT NOT NULL, commentaire VARCHAR(500) DEFAULT NULL,
  cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE medicaments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nom VARCHAR(150) NOT NULL UNIQUE, stock INT NOT NULL DEFAULT 0,
  seuil_alerte INT NOT NULL DEFAULT 10, prix INT NOT NULL DEFAULT 0, actif TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE mouvements_stock (
  id INT AUTO_INCREMENT PRIMARY KEY,
  medicament_id INT NOT NULL, quantite INT NOT NULL, motif VARCHAR(120) DEFAULT NULL, user_id INT DEFAULT NULL,
  cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (medicament_id) REFERENCES medicaments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─── Sauvegardes & archives de journaux ──────────────────────
CREATE TABLE sauvegardes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  type ENUM('base_manuelle','base_auto','logs_pdf','avant_restauration') NOT NULL,
  fichier VARCHAR(500) NOT NULL, taille INT NOT NULL DEFAULT 0,
  cree_par INT DEFAULT NULL,
  cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─── DONNÉES INITIALES : uniquement le super administrateur ──
-- Connexion : admin / admin   (à changer dès la première utilisation)
INSERT INTO users (login, password, role, nom_complet) VALUES
  ('admin', '$2y$10$DP7dLQ20AwJFmnF1sWD7HeFWa8tKZxrG8sC29WfhCLswtLP1CVzi.', 'superadmin', 'Super Administrateur');

-- Permissions par défaut (modifiables dans Administration → Permissions)
INSERT INTO permissions (role, perm) VALUES
 ('secretaire','accueil.gerer'),('secretaire','patients.creer'),('secretaire','patients.modifier'),('secretaire','dossier.voir'),
 ('secretaire','documents.imprimer'),('secretaire','caisse.gerer'),('secretaire','hospit.voir'),('secretaire','hospit.admettre'),
 ('secretaire','hospit.sortie_valider'),('secretaire','examens.voir'),('secretaire','vaccins.voir'),('secretaire','rdv.gerer'),
 ('infirmier','dossier.voir'),('infirmier','dossier.completer'),('infirmier','constantes.saisir'),('infirmier','hospit.voir'),
 ('infirmier','hospit.soigner'),('infirmier','examens.voir'),('infirmier','examens.preleve'),('infirmier','examens.resultat'),
 ('infirmier','vaccins.voir'),('infirmier','vaccins.administrer'),
 ('medecin','dossier.voir'),('medecin','dossier.completer'),('medecin','constantes.saisir'),('medecin','file.appeler'),
 ('medecin','consultation.faire'),('medecin','certificat.valider'),('medecin','documents.imprimer'),('medecin','hospit.voir'),
 ('medecin','hospit.soigner'),('medecin','hospit.sortie_proposer'),('medecin','examens.voir'),('medecin','examens.prescrire'),
 ('medecin','examens.valider'),('medecin','vaccins.voir'),('medecin','rdv.gerer'),
 ('medecin_chef','dossier.voir'),('medecin_chef','dossier.completer'),('medecin_chef','constantes.saisir'),('medecin_chef','file.appeler'),
 ('medecin_chef','consultation.faire'),('medecin_chef','certificat.valider'),('medecin_chef','documents.imprimer'),('medecin_chef','hospit.voir'),
 ('medecin_chef','hospit.soigner'),('medecin_chef','hospit.sortie_proposer'),('medecin_chef','examens.voir'),('medecin_chef','examens.prescrire'),
 ('medecin_chef','examens.valider'),('medecin_chef','examens.resultat'),('medecin_chef','vaccins.voir'),('medecin_chef','rdv.gerer'),
 ('medecin_chef','stats.voir'),('medecin_chef','patients.modifier');

-- Paramètres initiaux (tout est modifiable dans Administration → Paramètres)
INSERT INTO parametres (cle, valeur) VALUES
 ('etablissement','Ma Clinique'), ('devise','FCFA'),
 ('logs_retention_days','30'), ('backup_auto','1'), ('backup_keep','14'),
 ('mod_triage','1'), ('mod_facturation','1'), ('mod_rdv','1'), ('mod_sms','1'),
 ('mod_satisfaction','1'), ('mod_pharmacie','1'), ('mod_hospitalisation','1'), ('mod_examens','1'), ('mod_vaccins','1');

SET FOREIGN_KEY_CHECKS = 1;
