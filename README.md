<h1 align="center">🏥 HospiConnect</h1>

<p align="center">
  <b>Complete clinic management system: patient queue, medical records, consultations, lab, vaccines, hospitalisation, billing and pharmacy</b>
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8-777BB4?style=flat-square&logo=php&logoColor=white" />
  <img src="https://img.shields.io/badge/MySQL-MariaDB-4479A1?style=flat-square&logo=mysql&logoColor=white" />
  <img src="https://img.shields.io/badge/Bootstrap-5-7952B3?style=flat-square&logo=bootstrap&logoColor=white" />
  <img src="https://img.shields.io/badge/Works-Offline%20(LAN)-2E75B6?style=flat-square" />
  <img src="https://img.shields.io/badge/Version-3.0-1A3A5C?style=flat-square" />
  <img src="https://img.shields.io/badge/UI-French-lightgrey?style=flat-square" />
</p>

<p align="center">
  <img src="screenshots/dashboard.png" alt="Admin dashboard" width="90%">
</p>

---

## 📌 Overview

**HospiConnect** started as a **patient queue system** for a private clinic in Douala, Cameroon, and grew into a **full clinic management platform**. It follows the patient from the moment they arrive (queue ticket) through triage, consultation, lab tests, hospitalisation and discharge, and handles billing, mobile-money payments, appointments and the pharmacy.

It runs on the clinic's **local network** (one XAMPP server, every workstation in a browser) and **needs no internet connection**: all libraries are bundled and nothing loads from a CDN.

> This repository is a **demo version** with generic branding ("Clinique Démo"). It ships with an empty database and contains no patient data.

---

## ✨ Features

### 🎫 Patient queue
- **Tickets** for each service (`MG-001`, `PED-002`…) with three priority levels: standard, priority and emergency
- A **waiting-room display screen** (TV) that shows the called ticket and room, with a scrolling message
- Real-time queues through AJAX polling, with **call, recall, absent and done** actions
- A **QR code on the ticket** linking to a patient **tracking page** with estimated waiting time, plus a satisfaction survey
- **Alerts** when patients wait too long or when a queue gets too long, and an attendance forecast

### 🗂️ Medical record
- Complete patient file: identity, blood group, emergency contact, a **guardian for minors** and **duplicate detection**
- Vital signs, history and allergies, staff notes, visits, prescriptions, lab results, vaccines and invoices
- **Nurse triage** with a suggested priority
- **Doctor consultation**: history, examination, diagnosis, plan, prescription and certificates

### 🧪 Lab & vaccines
- A full lab circuit: **prescribed → invoiced → paid → sample taken → result → validated by the doctor**
- **Vaccination booklet** with automatically calculated next doses and **SMS reminders**

### 🛏️ Hospitalisation
- Room categories, rooms, beds and rates
- Medical request → admission (room, bed, consent, deposit) → **care follow-up** → discharge proposal → **cashier clearance** → validation
- **Stay invoice** and a **hospitalisation certificate generated automatically**

### 💰 Billing & pharmacy
- Cash desk with **cash, Orange Money and MTN MoMo**, receipts, partial payments and a daily cash report
- Financial reports and a rate catalogue
- **Pharmacy** stock management

### 📅 Appointments & notifications
- Appointments with printable **notices**, plus an **online booking page**
- **SMS / WhatsApp** messages (arrival, turn coming up, results ready) through a configurable gateway, and optional SMTP emails

### 🖨️ A4 documents
- Patient sheet, invoice, stay invoice, prescription, consultation and hospitalisation certificates, report, lab results, vaccination booklet, appointment notice and cash report
- Every document is **numbered**, marked **ORIGINAL then DUPLICATE**, and carries a **QR code** that can be checked on a public page (`verifier.php`), which deters forgery

### 🔐 Administration & security
| Role | Rights |
|---|---|
| **Super admin** | Everything, plus the **only one who can see and export the audit log** |
| **Admin** | Everything except the audit log: settings, backups, permissions, accounts |
| **Head doctor** | Supervision; manages doctors' and nurses' accounts and permissions |
| **Doctor** | Consultations, prescriptions, tests, hospitalisation decisions, certificates |
| **Nurse** | Triage, vital signs, care, samples, vaccines |
| **Secretary** | Reception, cash desk, admissions, discharge clearance, printing |

- A **permission matrix with checkboxes** for the clinical roles
- bcrypt passwords, CSRF tokens, prepared statements, lockout after failed logins and temporary passwords
- An **audit log** kept 30 days and then **archived to PDF automatically**
- **Database backup and restore** (manual or daily automatic), with a folder picker
- **Settings managed in the interface**: clinic name and logo, SMTP, SMS, modules and queue rules
- Modules can be turned on or off, there is a **dark mode**, and a start-up wizard guides the first configuration

---

## 🖼️ Screenshots

| Waiting-room display | Patient file |
|---|---|
| <img src="screenshots/waiting-room.png" width="100%"> | <img src="screenshots/patient-file.png" width="100%"> |

| Statistics & waiting alerts | Permission matrix |
|---|---|
| <img src="screenshots/stats.png" width="100%"> | <img src="screenshots/permissions.png" width="100%"> |

| Login |
|---|
| <img src="screenshots/login.png" width="60%"> |

---

## 🚀 Installation (XAMPP)

1. Clone the repository into `C:\xampp\htdocs\`:
   ```bash
   cd C:\xampp\htdocs
   git clone https://github.com/Junior-DJOUAKEP/Hospiconnect.git hospiconnect
   ```
2. Start **Apache** and **MySQL**, create a database `hospiconnect` (utf8mb4) in phpMyAdmin and **import `sql/hospiconnect.sql`**.
3. If needed, adjust `includes/config.php` (MySQL credentials and `APP_URL`).
4. Open **http://localhost/hospiconnect** and log in with **`admin` / `admin`**, then **change it immediately**.
5. Follow the start-up wizard: services → staff accounts → rates → rooms → lab and vaccine catalogues.

**Local network:** set `APP_URL` to `http://SERVER-IP/hospiconnect` so that every workstation and the waiting-room TV can connect.

**Emails (optional):** copy `PHPMailer.php`, `SMTP.php` and `Exception.php` into `includes/phpmailer/`, then set up SMTP in *Gestion → Paramètres*.

---

## 🧱 Tech Stack

| Layer | Technology |
|---|---|
| Backend | PHP 8 (no framework), PDO |
| Database | MySQL / MariaDB (35 tables) |
| Frontend | Bootstrap 5, Bootstrap Icons, vanilla JS (AJAX polling) |
| Charts / QR | Chart.js, qrcode.js |
| PDF | Built-in lightweight PDF generator |

```
hospiconnect/
├── modules/
│   ├── secretariat/  infirmier/  medecin/   # reception, triage, consultation
│   ├── dossier/  examens/  vaccins/          # medical record, lab, vaccines
│   ├── hospit/  caisse/  pharmacie/  rdv/    # hospitalisation, billing, pharmacy, appointments
│   ├── admin/                                # settings, users, permissions, stats, backups, audit
│   ├── affichage/                            # waiting-room TV screen
│   └── documents/                            # A4 printouts
├── api/          # AJAX endpoints (queue, tickets, kiosk, satisfaction)
├── includes/     # config, DB, permissions, helpers, backups, PDF
├── sql/          # database schema
├── suivi.php     # public patient tracking page (QR)
├── verifier.php  # public document verification page (QR)
└── rdv_en_ligne.php  # online appointment booking
```

---

## 👨‍💻 Author

Designed and developed by **Ing. Junior DJOUAKEP DIEKEP**, Computer Engineer & Web Developer, Douala, Cameroon.

[![GitHub](https://img.shields.io/badge/GitHub-Junior--DJOUAKEP-181717?style=flat-square&logo=github)](https://github.com/Junior-DJOUAKEP)
[![LinkedIn](https://img.shields.io/badge/LinkedIn-Junior%20DJOUAKEP-0A66C2?style=flat-square&logo=linkedin)](https://www.linkedin.com/in/junior-djouakep-diekep-6233591b2)
[![WhatsApp](https://img.shields.io/badge/WhatsApp-+237%20680%2003%2024%2038-25D366?style=flat-square&logo=whatsapp&logoColor=white)](https://wa.me/237680032438)

💼 *Running a clinic or hospital? Get in touch for a demo.*

---

© 2026 Junior DJOUAKEP DIEKEP. All rights reserved. This code is published as a portfolio demonstration.
