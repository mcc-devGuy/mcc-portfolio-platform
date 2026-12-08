# Build and Deployment Procedure

## Build approach
The cPanel account does not need Terminal or Composer. GitHub Actions creates a clean CodeIgniter 4 App Starter using Composer on a PHP 8.5 build runner, overlays the McCarney-owned application files, installs production dependencies, runs PHP syntax checks and asks CodeIgniter to list its routes.

The build is packaged as a ZIP artefact. The hosting account is not modified by the workflow.

## Triggering and inspecting the build
1. Open the repository's Actions tab.
2. Select **Build CodeIgniter application**.
3. Inspect the run and confirm all steps are green.
4. Download the `mcc-portfolio-ci4-build` artefact.
5. Keep the artefact as a deployment candidate only; do not upload it until the cPanel document root and SSL are verified.

## Deployment layout
Recommended layout, subject to confirming the actual cPanel home directory:

```
/home/ACCOUNT/
  portfolio-app/          # extracted CodeIgniter project root
    app/
    public/
    vendor/
    writable/
    .env
```

Set `apps.mc-carney.com` document root to `/home/ACCOUNT/portfolio-app/public`. The app, vendor, writable and .env directories must not be web-accessible.

If the hosting provider cannot set the subdomain document root to a folder outside `public_html`, ask support to set the document root to the project's `public` directory. Do not solve this by exposing the project root.

## First deployment procedure
1. Take a backup of the current empty subdomain document root, if it contains anything.
2. Upload and extract the ZIP outside the public web root. The ZIP contains a top-level `mcc-app` directory; rename it to `portfolio-app` if following the layout above.
3. Copy the starter `env` file to `.env`.
4. Set `CI_ENVIRONMENT = production` in `.env`.
5. Set the correct `app.baseURL` to `https://apps.mc-carney.com/`.
6. Ensure `writable/` is writable by the PHP process, without granting broad permissions to the whole project.
7. Point the subdomain document root to `portfolio-app/public`.
8. Confirm the SSL certificate is active.
9. Open `https://apps.mc-carney.com/` and verify redirect/language behaviour, CSS/JS loading, theme switching and mobile navigation.
10. If an error occurs, restore the previous document root and do not expose debug output publicly.

## Security notes
- Never upload or commit a real production `.env`.
- Never put `app/`, `vendor/`, `writable/` or secrets under a public document root.
- Do not use the development environment on the public server.
- Do not point the app to the corporate website's database.
- No database is required for this initial static product overview; provision a dedicated database only when assessment persistence is implemented.
- Keep the corporate website and Academy untouched.

## Current release boundary
The current shell is a Phase 1 visual and routing foundation. The three product tiles are labelled as in preparation; they are not functioning compliance assessments yet. Do not advertise them as operational until their source-backed rules, bilingual content, tests and result workflows are implemented and reviewed.
