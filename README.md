# Cabinet API (`cabinet-api`)

A RESTful medical clinic ("cabinet") management backend built with **Laravel** and **Laravel Sanctum**. It manages authentication, role-based access control (Admin, Doctor, Patient), appointment scheduling with conflict prevention, medical consultations, prescriptions, and role-specific dashboards.

---

## Table of Contents

1. [Tech Stack & Architecture](#tech-stack--architecture)
2. [User Roles & Permissions](#user-roles--permissions)
3. [Data Models & Relationships](#data-models--relationships)
4. [Application Services & Functions](#application-services--functions)
5. [API Endpoints Reference](#api-endpoints-reference)
   - [Authentication & Account](#1-authentication--account)
   - [Dashboard](#2-dashboard)
   - [Doctors](#3-doctors)
   - [Patients](#4-patients)
   - [Appointments](#5-appointments)
   - [Consultations](#6-consultations)
   - [Prescriptions](#7-prescriptions)
6. [Testing](#testing)

---

## Tech Stack & Architecture

- **Framework:** Laravel (PHP)
- **Authentication:** Laravel Sanctum (`auth:sanctum` Bearer token authentication)
- **Authorization:** Custom `EnsureRole` middleware (`role:...`) + controller-level resource ownership checks (`authorizeAccess`)
- **Directory Structure:**
  ```text
  app/
  ├── Http/
  │   ├── Controllers/Api/
  │   │   ├── AppointmentController.php
  │   │   ├── AuthController.php
  │   │   ├── ConsultationController.php
  │   │   ├── DashboardController.php
  │   │   ├── DoctorController.php
  │   │   ├── PatientController.php
  │   │   └── PrescriptionController.php
  │   └── Middleware/
  │       └── EnsureRole.php
  ├── Models/
  │   ├── Appointment.php
  │   ├── Consultation.php
  │   ├── Doctor.php
  │   ├── Patient.php
  │   ├── Prescription.php
  │   ├── PrescriptionItem.php
  │   └── User.php
  └── Services/
      └── AppointmentScheduler.php
  routes/
  ├── api.php
  ├── console.php
  └── web.php
  ```

---

## User Roles & Permissions

The system enforces access control across three roles (`admin`, `doctor`, `patient`) via `EnsureRole`:

| Capability | Admin | Doctor | Patient |
| :--- | :---: | :---: | :---: |
| Register / Login / Logout / Profile / Change Password | Yes | Yes | Yes |
| View Dashboard (role-specific payload) | Yes | Yes | Yes |
| List & View Doctors | Yes | Yes | Yes |
| Create & Update Doctors | Yes | No | No |
| List & View Patients | Yes | Yes | No |
| Create, Update & Deactivate/Delete Patients | Yes | No | No |
| List & View Appointments | All | Own | Own |
| Request / Create Appointment | Yes | No | Yes |
| Update & Confirm Appointment | Yes | No | No |
| Cancel Appointment | Yes | No | Own |
| List & View Consultations | No | Own | Own |
| Create & Update Consultations | No | Own | No |
| List & View Prescriptions | No | Own | Own |
| Create & Update Prescriptions | No | Own | No |

---

## Data Models & Relationships

### `User` (`app/Models/User.php`)
- **Relationships:**
  - `patient(): HasOne` — Linked patient profile when role is `patient`.
  - `doctor(): HasOne` — Linked doctor profile when role is `doctor`.
- **Helper Methods:**
  - `isAdmin(): bool`
  - `isDoctor(): bool`
  - `isPatient(): bool`

### `Doctor` (`app/Models/Doctor.php`)
- **Relationships:**
  - `user(): BelongsTo` — Associated `User` account.
  - `appointments(): HasMany` — Appointments assigned to this doctor.

### `Patient` (`app/Models/Patient.php`)
- **Relationships:**
  - `user(): BelongsTo` — Associated `User` account.
  - `appointments(): HasMany` — Appointments booked for this patient.

### `Appointment` (`app/Models/Appointment.php`)
- **Relationships:**
  - `patient(): BelongsTo` — Patient who booked the appointment.
  - `doctor(): BelongsTo` — Assigned doctor.
  - `consultation(): HasOne` — Consultation recorded after the appointment is confirmed.
- **Lifecycle:** Created in `pending` status -> confirmed by Admin (`confirmed`) -> eligible for Consultation -> cancelled (`cancelled`, freeing the time slot).

### `Consultation` (`app/Models/Consultation.php`)
- **Relationships:**
  - `appointment(): BelongsTo` — Must belong to a confirmed appointment owned by the acting doctor.
  - `prescriptions(): HasMany` — Prescriptions issued during the consultation.

### `Prescription` (`app/Models/Prescription.php`)
- **Relationships:**
  - `consultation(): BelongsTo` — Parent consultation.
  - `items(): HasMany` — Medication/treatment line items (`PrescriptionItem`, minimum 1 required).

### `PrescriptionItem` (`app/Models/PrescriptionItem.php`)
- **Relationships:**
  - `prescription(): BelongsTo` — Parent prescription.

---

## Application Services & Functions

### `AppointmentScheduler` (`app/Services/AppointmentScheduler.php`)
- `hasConflict(int $doctorId, string $date, string $start, string $end, ?int $ignoreId = null): bool`
  - Checks whether a doctor already has an active (non-cancelled) appointment overlapping `[start, end]` on `date`.
  - Accepts `$ignoreId` so updating an existing appointment excludes itself from conflict detection.

### `EnsureRole` (`app/Http/Middleware/EnsureRole.php`)
- `handle(Request $request, Closure $next, string ...$roles): Response`
  - Verifies that the authenticated user has one of the allowed roles; rejects unauthorized roles with `403 Forbidden`.

### Controller Methods (`app/Http/Controllers/Api/`)
- **`AuthController`:** `register()`, `login()`, `logout()`, `me()`, `changePassword()`, `profile(User $user)` *(private)*
- **`DashboardController`:** `__invoke()` *(single-action controller returning role-based metrics)*
- **`DoctorController`:** `index()`, `show()`, `store()`, `update()`
- **`PatientController`:** `index()`, `show()`, `store()`, `update()`, `destroy()`
- **`AppointmentController`:** `index()`, `show()`, `store()`, `update()`, `confirm()`, `cancel()`, `authorizeAccess()` *(private)*, `assertAvailable()` *(private)*
- **`ConsultationController`:** `index()`, `show()`, `store()`, `update()`, `authorizeAccess()` *(private)*
- **`PrescriptionController`:** `index()`, `show()`, `store()`, `update()`, `authorizeAccess()` *(private)*

---

## API Endpoints Reference

All `/api/*` endpoints expect `Accept: application/json`. Protected endpoints require the header:
```http
Authorization: Bearer <sanctum_token>
```

### 1. Authentication & Account

| Method | Endpoint | Auth / Role | Rate Limit | Description |
| :--- | :--- | :--- | :--- | :--- |
| `POST` | `/api/register` | Public | `10 req/min` | Register a new patient account and return an API token. |
| `POST` | `/api/login` | Public | `5 req/min` | Authenticate an active user and return an API token. Inactive accounts are rejected. |
| `POST` | `/api/logout` | `auth:sanctum` | — | Revoke the current access token. |
| `GET` | `/api/me` | `auth:sanctum` | — | Return the authenticated user's profile and linked `doctor`/`patient` relation. |
| `PUT` | `/api/me/password` | `auth:sanctum` | — | Change the authenticated user's password. |

### 2. Dashboard

| Method | Endpoint | Auth / Role | Description |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/dashboard` | `auth:sanctum` | Returns statistics and overview data tailored to the user's role (`admin`, `doctor`, or `patient`). |

### 3. Doctors

| Method | Endpoint | Auth / Role | Description |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/doctors` | `auth:sanctum` | List doctors. |
| `GET` | `/api/doctors/{doctor}` | `auth:sanctum` | Retrieve details for a specific doctor. |
| `POST` | `/api/doctors` | `role:admin` | Create a new doctor user and profile. |
| `PUT` | `/api/doctors/{doctor}` | `role:admin` | Update an existing doctor's details. |

### 4. Patients

| Method | Endpoint | Auth / Role | Description |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/patients` | `role:admin,doctor` | List patients. |
| `GET` | `/api/patients/{patient}` | `role:admin,doctor` | Retrieve details for a specific patient. |
| `POST` | `/api/patients` | `role:admin` | Create a new patient record. |
| `PUT` | `/api/patients/{patient}` | `role:admin` | Update an existing patient's record. |
| `DELETE` | `/api/patients/{patient}` | `role:admin` | Deactivate/delete a patient account. |

### 5. Appointments

| Method | Endpoint | Auth / Role | Description |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/appointments` | `auth:sanctum` | List appointments scoped to the authenticated user's role. |
| `GET` | `/api/appointments/{appointment}` | `auth:sanctum` | View a single appointment (ownership enforced). |
| `POST` | `/api/appointments` | `role:admin,patient` | Request a new appointment (`pending`). Validates future date, `end > start`, and no overlapping slot for the same doctor. |
| `PUT` | `/api/appointments/{appointment}` | `role:admin` | Update appointment details/time slot with conflict re-validation. |
| `POST` | `/api/appointments/{appointment}/confirm` | `role:admin` | Confirm a pending appointment. |
| `POST` | `/api/appointments/{appointment}/cancel` | `role:admin,patient` | Cancel an appointment (patients can only cancel their own), freeing the time slot. |

### 6. Consultations

| Method | Endpoint | Auth / Role | Description |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/consultations` | `role:doctor,patient` | List consultations belonging to the doctor or patient. |
| `GET` | `/api/consultations/{consultation}` | `role:doctor,patient` | View a consultation (restricted to the owning doctor and patient). |
| `POST` | `/api/consultations` | `role:doctor` | Record a consultation for a `confirmed` appointment assigned to the authenticated doctor. |
| `PUT` | `/api/consultations/{consultation}` | `role:doctor` | Update an existing consultation owned by the doctor. |

### 7. Prescriptions

| Method | Endpoint | Auth / Role | Description |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/prescriptions` | `role:doctor,patient` | List prescriptions belonging to the doctor or patient. |
| `GET` | `/api/prescriptions/{prescription}` | `role:doctor,patient` | View a prescription and its items (ownership enforced). |
| `POST` | `/api/prescriptions` | `role:doctor` | Create a prescription linked to a consultation (requires at least one item). |
| `PUT` | `/api/prescriptions/{prescription}` | `role:doctor` | Update a prescription and its items. |

---

## Testing

The application includes PHPUnit feature and unit tests under `tests/`:

- `tests/Feature/AuthTest.php` — Registration, password hashing, login/inactive account checks, Sanctum auth protection, and password changes.
- `tests/Feature/AppointmentTest.php` — Pending creation, doctor slot overlap checks, cross-doctor availability, date/time validation, confirmation, cancellation slot release, and role/ownership isolation.
- `tests/Feature/MedicalFlowTest.php` — End-to-end consultation and prescription workflow, item validation, confirmed-appointment/owner-doctor rules, patient privacy, admin management routes, and role-based dashboards.

Run the full test suite:

```bash
php artisan test
```