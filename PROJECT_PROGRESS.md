# Teacher Portal Project Progress

**Report date:** 26 October 2026

## Completed

- Configured the backend to use the `school_teacher_portal_db` database from the project schema.
- Added the root Apache rewrite so `/teacher_portal/api/...` reaches the PHP API router.
- Added teacher registration with server-side validation, password hashing, and initial `Pending` approval status.
- Added login checks that deny pending or rejected accounts and issue eight-hour bearer sessions for approved accounts. Tokens are stored hashed in the database.
- Added administrator-only endpoints to list pending teacher registrations and approve or reject them. Approval actions are recorded in the audit log.
- Added administrator-only setup endpoints and UI for listing/creating academic terms, switching the current term, listing approved teacher accounts and active teaching staff, creating teaching staff, and linking approved teacher accounts to unlinked staff records.
- Added a CLI-only initial administrator creation script; public registration cannot assign the administrator role.
- Connected the mobile login and registration forms to the backend and added an administrator review screen.
- Added the first teacher dashboard screen, displaying the signed-in teacher, current term, and only that teacher's current-term class/subject allocations.
- Added an authenticated teacher dashboard API endpoint that restricts access to approved teacher accounts and resolves allocations through the linked staff record.
- Added explicit dashboard setup states for an unlinked staff profile, missing current term, and no allocations; it does not fabricate class data.
- Added repeatable local demo data for the synthetic teacher: a linked staff profile, current term, Primary 5 Blue class, English subject, and class-teacher allocation.
- Added platform-specific API URLs: localhost for web and the computer's current Wi-Fi IP for native devices. Added a development CORS allowlist for the Expo web ports.
- Updated login and registration shadow styles to `boxShadow`.

## Verification Completed

- API root returned HTTP 200 through Apache.
- API root also returned HTTP 200 via the computer's current Wi-Fi address `10.20.1.69`.
- Registration created a teacher in `Pending` status; attempting to log in before approval was denied.
- Unauthenticated access to the administrator queue returned HTTP 401.
- Administrator login and pending queue access succeeded.
- Administrator approval succeeded; the teacher then logged in successfully.
- CORS preflight checks succeeded for the local Expo web origins on ports 8081 and 8082.
- Expo web, Android, and iOS bundles exported successfully.
- PHP syntax checks passed for the authentication endpoints and administrator bootstrap.
- Teacher dashboard endpoint returned the signed-in teacher and accurate setup state from the live database (no staff link, no current term, zero allocations).
- Web and Android bundles passed after the dashboard was added.
- Admin setup API rejected anonymous term access with HTTP 401 and returned terms, approved teachers, and active staff to an authenticated administrator.
- Created a synthetic Term 2 and switched current-term status to it, then restored demo Term 1 as current.
- Registered and approved a synthetic setup-flow teacher, created a synthetic teaching staff record, and linked the account successfully.
- Admin setup screen and navigation passed web and Android bundle builds; PHP syntax checks passed for setup endpoints.
- Applied `backend/database/dashboard-demo-data.sql`; the authenticated dashboard API returned the expected current-term class allocation.
- Signed in through the browser and verified the rendered dashboard shows Term 1 2026/2027 and Primary 5 Blue / English. Checked the view at a 390px mobile-width viewport.

## Database and Test Data

- Database: `school_teacher_portal_db`.
- The approval migration and `auth_tokens` table are present in the local database.
- The optional `phone` column was added to the local `users` table. Fresh installations should run `backend/database/auth-approval-migration.sql`, followed by `backend/database/auth-registration-phone-migration.sql`.
- A local test administrator and a synthetic teacher account were created for verification. The synthetic teacher was approved. No passwords or bearer tokens are recorded here.
- A second synthetic teacher and teaching staff record were created to verify administrator account linking. They are test records and have no class allocations.
- A non-current Term 2 for 2026/2027 was added to exercise term management; demo Term 1 remains current.
- The local database contains one clearly marked demo staff profile, current term, class, subject, and allocation tied to `portal-test-teacher@example.test`. The demo SQL script is for local development only and should not be used in production.

## Product Direction

- The administrator is responsible for maintaining school setup data; teachers should not need demo or manually inserted records to use their allocated workspace.
- The administrator workspace should manage academic terms, staff records and teacher-account links, classes, subjects, and class/subject allocations. Teacher allocation visibility remains restricted to the signed-in teacher's approved staff record and current term.
- Build administration in dependency order: terms and staff links first, then classes and subjects, then allocations. This setup flow supplies the real data used by teacher dashboard and classroom workflows.

## Environment Notes

- Expo Web was tested at `http://localhost:8082` because port 8081 was occupied at that time.
- The native API URL currently uses `10.20.1.69`. This is a DHCP address and may change; update `mobile/src/api/client.js` if the computer receives another Wi-Fi IP. Expo's Metro URL uses the same host on port `8081`; the PHP API uses Apache on port `80`.
- A real Android phone must be on a network that can reach the computer, and Windows Firewall must allow Apache HTTP traffic on the private network.
- A registration attempt using an existing email correctly returns HTTP 409 Conflict; test registration with a new email address.

## Remaining Work

- Extend administrator setup with class and subject management, followed by class/subject allocations for linked teaching staff.
- Verify registration, administrator review, and teacher login on a physical Android phone.
- Replace the local demo records with administrator-managed school data before production use.
- Build the next dashboard workflows incrementally: class register, schemes and lesson plans, marks and assignments, learning materials, incidents, and parent contacts.
- Add secure persistent mobile token storage; the current auth session exists only in app memory and ends when the app reloads.
- Decide whether to retain the temporary synthetic accounts or remove them after testing.
- Review the 10 moderate npm audit findings reported after installing Expo Web dependencies.
- Investigate the remaining `pointerEvents` deprecation warning if it persists; it did not appear in the login or registration app styles inspected.

## Account Recovery and Initial Admin Setup

- Added `backend/admin-setup.php`, a browser-based administrator recovery/setup page restricted to loopback requests. It creates the first administrator when none exists, or sets a new password for exactly one active administrator. Password changes revoke existing sessions and are recorded in the audit log; the administrator account and linked history are preserved.
- Email-based password recovery is paused: the app link and public API routes are removed. The local Resend config is not read by the application.
- The earlier password-reset-token migration/table remains in the local database but is unused while email recovery is paused; no token endpoint is exposed.
- Local administrator setup/recovery URL: `http://localhost/teacher_portal/backend/admin-setup.php`. Use it on the computer running XAMPP, then sign in with the existing administrator email and newly selected password.