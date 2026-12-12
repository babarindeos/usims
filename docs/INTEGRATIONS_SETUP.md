# Setting up Moodle and single sign-on

Both integrations are off until their environment variables are set on the server. Nothing is
simulated: with them unset, the Moodle dashboard says "not configured" and the login page shows
only password sign-in.

## Moodle 4.5

1. In Moodle, enable web services (Site administration > Advanced features) and the REST protocol
   (Server > Web services > Manage protocols).
2. Create a dedicated user, for example `usims-integration`, and a role for it with only the
   capabilities the functions below need (`moodle/user:create`, `moodle/user:update`,
   `moodle/course:create`, `moodle/course:update`, `enrol/manual:enrol`, `enrol/manual:unenrol`,
   `moodle/course:viewhiddencourses`, `moodle/user:viewdetails`, `webservice/rest:use`). Assign it
   in the system context.
3. Create an external service (Server > Web services > External services) restricted to authorised
   users, add that user, and add exactly these functions:
   `core_webservice_get_site_info`, `core_user_get_users_by_field`, `core_user_create_users`,
   `core_user_update_users`, `core_course_get_courses_by_field`, `core_course_create_courses`,
   `core_course_update_courses`, `enrol_manual_enrol_users`, `enrol_manual_unenrol_users`.
4. Make sure the manual enrolment method is enabled for new courses (Plugins > Enrolments).
5. Create a token for the user and service (Server > Web services > Manage tokens). Optionally
   restrict it to the USIMS server's IP address.
6. On the USIMS server set `MOODLE_URL` (for example `https://lms.example.edu`) and `MOODLE_TOKEN`,
   then restart the queue worker. Keep the token in the server's secret store, never in git.
7. In USIMS open Integrations > Moodle, press "Check connection", and review the sync policy:
   - role ids must match Moodle's (Site administration > Users > Define roles)
   - the course category id is where new courses are created
   - the sign-in method for new users should be `oauth2` (or `oidc`) when Moodle signs in through
     the same identity provider as USIMS, so students never get a separate Moodle password.
8. Press "Find missing items" to queue courses and enrolments that already exist in USIMS.

The scheduler must run (`php artisan schedule:work` or a cron entry for `schedule:run`) so that
`lms:sync` retries every minute and `lms:reconcile` runs hourly. A queue worker processes new
changes straight away.

## Keycloak (or any OpenID Connect provider)

1. In the realm, create a confidential OpenID Connect client, for example `usims`:
   - Client authentication on, standard flow on, direct access grants off
   - Valid redirect URI: `https://<api host>/auth/oidc/callback`
   - Web origin: the USIMS front-end origin
   - PKCE method S256 (Advanced settings)
2. Make sure the `email` and `email_verified` claims are released (default `email` scope), and
   that user emails are verified in the realm. USIMS matches the verified email to an existing
   USIMS account; it never creates accounts from sign-on.
3. Enforce MFA in Keycloak (required action "Configure OTP", or a conditional OTP flow for staff
   groups). USIMS relies on the provider for MFA when SSO is used.
4. On the USIMS server set `OIDC_ISSUER` (for example
   `https://sso.example.edu/realms/university`), `OIDC_CLIENT_ID`, `OIDC_CLIENT_SECRET` and,
   optionally, `OIDC_LABEL` for the button text. The issuer must serve
   `/.well-known/openid-configuration`.
5. The front end and the API must share a site (same domain or a reverse proxy) so the session
   cookie set after the callback is sent with API calls, exactly as for password sign-in.

For Moodle to use the same identity provider, add an OAuth 2 service in Moodle (Server > OAuth 2
services > Custom) pointing at the same realm with its own client, map `idnumber` or `email` as
the user-matching field, and keep `lms_auth` set to `oauth2`.
