# Build and Deployment Procedure

## Build approach
The cPanel account does not need Terminal or Composer. GitHub Actions creates a clean CodeIgniter 4 App Starter using Composer on a PHP 8.5 build runner, overlays the McCarney-owned application files, installs production dependencies, runs PHP syntax checks and asks CodeIgniter to list its routes.

The workflow packages the complete application (including production Composer dependencies) as a ZIP and creates a SHA-256 checksum. The package is retained as a GitHub Actions artefact for 14 days. The hosting account is not modified during an ordinary build.

## Build and optional FTPS staging upload
1. Open the repository's Actions tab and select **Build CodeIgniter application**.
2. For an ordinary verification build, use **Run workflow** and leave **Upload to staging** unchecked.
3. For an FTPS staging upload, first add these repository Actions secrets under **Settings → Secrets and variables → Actions**:
   - `FTP_SERVER`: `ftp.mc-carney.com`
   - `FTP_USERNAME`: `deploy@apps.mc-carney.com`
   - `FTP_PASSWORD`: the password for the restricted deployment account
   - `FTP_PORT`: `21` (optional; the workflow defaults to 21)
4. Run the workflow manually and explicitly check **Upload to staging**.
5. The workflow uploads the ZIP and its `.sha256` checksum to the root of the restricted FTPS account. That account should map only to `/home/carney/deploy-apps/`.
6. Use Cyberduck to confirm that both files appear in the staging folder. Do not share the FTP password or place it in the repository.
7. Verify the checksum before extracting the package. Treat the upload as incomplete if the checksum file is missing or does not match.

The upload uses explicit FTPS with certificate verification and passive mode. No FTP password is written into the repository or printed by the workflow. The FTPS upload is manual opt-in; pushes and pull-request builds do not deploy.

## Confirmed hosting layout

```
/home/carney/
  deploy-apps/          # restricted FTPS staging area only
  portfolio-app/        # CodeIgniter application root
    app/
    public/
    vendor/
    writable/
    .env                 # production-only; never committed
  apps.mc-carney.com/    # existing subdomain document root; verify before changing
  [existing corporate site and Academy remain untouched]
```

The intended subdomain document root is `/home/carney/portfolio-app/public`. Confirm the actual document root in cPanel before changing it. The app, vendor, writable and .env directories must not be web-accessible.

## Controlled first promotion
The FTPS account is deliberately restricted to the staging directory. It cannot promote files into `portfolio-app` or change the subdomain document root. This is intentional: it prevents the deployment credential from modifying the corporate website or Academy.

For the first release:
1. Confirm the current subdomain document root and SSL certificate in cPanel.
2. Back up the current subdomain document root and any existing `portfolio-app` files.
3. In cPanel File Manager, inspect the staged ZIP and checksum. Verify the SHA-256 checksum before extraction.
4. Extract the ZIP into a temporary release folder outside the public web root. The ZIP contains a top-level `mcc-app` directory.
5. Copy the starter `env` file to `.env` in the application root; set `CI_ENVIRONMENT = production` and `app.baseURL = 'https://apps.mc-carney.com/'`. Keep real secrets only in this server-side file.
6. Ensure `writable/` is writable by the PHP process without granting broad permissions to the whole project.
7. Once the release has been inspected, promote it to `/home/carney/portfolio-app/` using cPanel File Manager. Preserve the existing production `.env` and any required runtime data on later releases.
8. Set or confirm the subdomain document root as `/home/carney/portfolio-app/public` only after verifying that the path exists and the app is ready.
9. Open `https://apps.mc-carney.com/` and verify language detection, CSS/JS loading, theme switching and mobile navigation.
10. If an error occurs, restore the previous document root or backed-up release. Do not expose debug output publicly.

Do not attempt to automate promotion until we have verified the cPanel document-root configuration and tested the first controlled release. The FTPS account must remain restricted to `deploy-apps`.

## Security notes
- Never upload or commit a real production `.env`.
- Never put `app/`, `vendor/`, `writable/` or secrets under a public document root.
- Do not use the development environment on the public server.
- Do not point the app to the corporate website's database.
- No database is required for this initial static product overview; provision a dedicated database only when assessment persistence is implemented.
- Keep the corporate website and Academy untouched.

## Current release boundary
The current shell is a Phase 1 visual and routing foundation. The three product tiles are labelled as in preparation; they are not functioning compliance assessments yet. Do not advertise them as operational until their source-backed rules, bilingual content, tests and result workflows are implemented and reviewed.
