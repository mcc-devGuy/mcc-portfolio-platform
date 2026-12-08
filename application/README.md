# McCarney application layer

This directory contains McCarney-owned application code and assets that are overlaid onto the official CodeIgniter 4 App Starter during the reproducible build.

The framework skeleton and Composer dependencies are generated from the official `codeigniter4/appstarter` package by the GitHub Actions workflow. Do not copy framework `system/` files into this directory.

- `app/`: McCarney controllers, routes and views.
- `public/assets/`: local CSS and JavaScript assets.
- Supported initial locales: English and German.
- Appearance modes: Light, Dark and Auto/System.
