# Journal des changements

## v3.0 — Hospitalisation, droits et administration
- Base de données vide à l'installation : seul le compte superadmin (admin / admin)
- Profils : super administrateur, administrateur, médecin chef, médecin, infirmier, secrétaire (la secrétaire tient la caisse)
- Matrice de permissions à cocher ; l'administrateur a tous les droits sauf le journal d'audit (superadmin uniquement)
- Réinitialisation de mot de passe (superadmin, admin, médecin chef) avec mot de passe provisoire à changer
- Paramètres du système modifiables dans l'interface (établissement, logo, sécurité, SMTP, SMS, modules, files d'attente)
- Sauvegarde / restauration de la base, sélecteur de dossier cliquable, sauvegarde automatique quotidienne
- Journal d'audit : conservation 30 jours (réglable), archivage automatique en PDF avant suppression, impression, export PDF/CSV
- Hospitalisation : chambres et tarifs, demande médicale, admission, suivi des soins, facturation du séjour, sortie avec quitus caisse, certificat automatique
- Examens (circuit paiement → prélèvement → résultat → validation) et vaccins (carnet, rappels)
- Impressions A4 numérotées (ORIGINAL / DUPLICATA) avec QR de vérification
- Tableaux de bord : administrateur (assistant de démarrage), médecin chef, statistiques étendues
- Anti-doublon patient, tuteur pour les mineurs

## v2.0 — Gestion de clinique
- Dossier patient complet (identité enrichie, constantes, antécédents/allergies, notes du personnel, visites, ordonnances)
- Consultation médecin, ordonnances imprimables, facturation des actes
- Triage infirmier avec priorité suggérée
- Caisse (espèces, Orange Money, MTN MoMo), reçus, rapport financier
- Rendez-vous + prise de RDV en ligne
- Ticket QR + page de suivi patient + satisfaction
- SMS / WhatsApp (arrivée, tour proche, examens prêts) ; email devenu facultatif
- Pharmacie et stock ; alertes dirigeant ; prévision d'affluence ; attente estimée
- Modules activables, mode sombre, nouveaux rôles (infirmier, caissier, pharmacien)

## v1.1
- Corrections : dashboard admin, stats, file médecin, écran salle, dates FR, hash des mots de passe par défaut
