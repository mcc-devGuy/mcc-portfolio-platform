# McCarney Portfolio Platform

A modular digital product platform operated by McCarney Consulting GmbH.

## Purpose
Provide a shared foundation for practical business assessments, compliance-readiness tools, action plans and reports. The first planned products are FristenPilot, E-Rechnung readiness and NIS2 readiness.

## Architecture
See:
- [Platform architecture](docs/ARCHITECTURE.md)
- [Platform database blueprint](docs/DATABASE_BLUEPRINT.md)
- [Product module architecture](docs/PRODUCT_MODULES.md)
- [Common layout and navigation](docs/USER_INTERFACE.md)
- [McCarney website visual reference](docs/BRAND_REFERENCE.md)
- [Phase 1 infrastructure baseline](docs/PHASE_1_BASELINE.md)
- [Production security release gate](docs/SECURITY_RELEASE_GATE.md)
- [Platform administration backend](docs/PLATFORM_ADMINISTRATION.md)

## Environment
- Application host: https://apps.mc-carney.com
- Repository: https://github.com/mcc-devGuy/mcc-portfolio-platform
- Corporate website: `mc-carney.com`; platform: `apps.mc-carney.com`; Academy: `academy.mc-carney.com` is a candidate hostname pending verification.
- Corporate website, platform and Academy remain separate applications. Academy integration is planned, not yet implemented, and must not disrupt its current operation.
- PHP 8.0 is the currently reported hosting version. A supported PHP version must be enabled for this application before installing the selected CodeIgniter 4 release.

## Status
Phase 1 architecture and interface specification are documented. Hosting configuration, supported PHP runtime, database provisioning, storage capacity, SSL and deployment remain subject to verification. Production release is blocked until the security release gate is evidenced and explicitly approved. No production deployment is authorised by this documentation alone.
