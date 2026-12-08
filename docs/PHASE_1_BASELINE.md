# Phase 1 — Infrastructure Baseline

**Application:** apps.mc-carney.com  
**Repository:** mcc-devGuy/mcc-portfolio-platform  
**Baseline date:** 8 December 2026

## User-confirmed facts
- The application subdomain has been created.
- The GitHub repository has been created.
- The main website is CodeIgniter-based.
- The website and LMS share the same cPanel account.
- Source code is maintained both locally and on GitHub.
- cPanel access is available.
- The currently reported PHP version is 8.0.
- The total account storage is reported as 1 GB.

## Visual reference
A screenshot of the McCarney homepage has been supplied. It establishes a white compact header, black/dark hero/content treatment, blue call-to-action styling, restrained typography and the McCarney mark. See USER_INTERFACE.md for the derived interface requirements.

## Repository inspection
At the time of this baseline, the connected GitHub repository returned an empty-repository response. Initial documentation files are being committed to establish the project baseline. No pre-existing application code was available to review.

## Open verification items
- DNS resolution and propagation for the subdomain.
- SSL certificate status.
- Exact subdomain document root.
- PHP 8.4/8.5 availability for this subdomain only.
- Required PHP extensions and Composer availability.
- MySQL/MariaDB version and account/database limits.
- Actual disk usage, free quota and inode headroom within the reported 1 GB.
- Backup destination, retention and restore test.
- Original website source/CSS and logo asset inspection to extract exact brand tokens.

## Constraints and safeguards
- Do not change PHP version assignments for the corporate website or Academy.
- Do not alter or overwrite existing production applications.
- Do not store production secrets in Git.
- Do not point the subdomain at the application root; public document root must be the framework public directory.
- Do not deploy application code until supported runtime and storage capacity are confirmed.

## Phase 1 status
Partially complete. Domain and repository creation are user-confirmed. Architecture and interface specifications are documented. Runtime, hosting, database, SSL, DNS, storage and deployment checks remain open.
