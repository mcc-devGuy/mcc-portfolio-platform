# Application Bootstrap — PHP 8.5 and CodeIgniter 4

## Important clarification
CodeIgniter is not a PHP extension and is not normally enabled through a cPanel switch. It is installed as part of the application source code using Composer (or by deploying the official application starter release). Selecting PHP 8.5 for the subdomain configures the runtime; it does not install the framework.

## Selected compatibility baseline
- PHP runtime: 8.5 on `apps.mc-carney.com` only.
- Framework: CodeIgniter 4.7.7 or a later stable compatible patch.
- Required extensions: `intl`, `mbstring`.
- MySQL use: verify `mysqli` and/or `mysqlnd`.
- Composer: use a current Composer 2 release.
- Verify both the PHP version used by the web server and the PHP version used by CLI/Composer.

Official references:
- https://codeigniter.com/user_guide/intro/requirements.html
- https://codeigniter.com/user_guide/installation/installing_composer.html
- https://codeigniter.com/user_guide/installation/deployment.html

## Safe bootstrap procedure

### A. Inspect the repository first
Clone the existing repository and inspect its contents. It already contains project documentation; preserve it.

```bash
git clone https://github.com/mcc-devGuy/mcc-portfolio-platform.git
cd mcc-portfolio-platform
git status
find . -maxdepth 3 -type f
```

### B. Confirm runtime and Composer
Run in the environment where the application will be built:

```bash
php -v
php -m
composer --version
composer diagnose
```

Confirm PHP 8.5 and required extensions are available to CLI. If cPanel's CLI `php` points to another version, use the provider's documented PHP 8.5 binary path or build locally with PHP 8.5 and deploy the tested artefact.

### C. Generate the framework starter separately
Do not overwrite the documentation repository in place. Generate the starter in a temporary sibling directory:

```bash
composer create-project codeigniter4/appstarter mcc-ci4-starter
cd mcc-ci4-starter
composer show codeigniter4/framework
```

Verify that the resolved framework version is 4.7.7 or later and that Composer reports no platform requirement errors. Keep the generated `composer.lock`.

### D. Merge deliberately
Copy the generated application files into the portfolio repository while preserving:
- `docs/` and existing README content;
- `.git/` from the cloned repository;
- any project-specific documentation and configuration.

Review the resulting diff before committing. Do not copy any real `.env`, production credentials, logs, caches or generated customer data.

### E. Configure cPanel only after local tests
- Set `apps.mc-carney.com` document root to the project's `public/` directory.
- Keep `app/`, `vendor/`, `writable/` and `.env` outside the public document root where possible.
- Use a dedicated database and database user.
- Set production environment and secrets outside Git.
- Confirm SSL and test the deployment with a minimal health route.
- Keep the corporate website and Academy untouched.

## Do not do these things
- Do not install CodeIgniter 3 for this new application.
- Do not change PHP versions for the main website or Academy.
- Do not point the subdomain to the project root.
- Do not commit `.env` or credentials.
- Do not run destructive migrations against another application database.
- Do not deploy until the 1 GB disk usage and backup capacity are understood.
