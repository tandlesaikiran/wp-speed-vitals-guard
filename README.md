# WP Speed Vitals Guard

Lightweight WordPress performance & Core Web Vitals optimizer built to improve LCP, INP, and CLS without heavy page-cache conflicts.

## Features
- **LCP Hero Optimization:** Automatically preloads the above-the-fold LCP hero image and skips native lazy-loading on hero media (`fetchpriority="high"`).
- **Non-Blocking JavaScript:** Safely defers eligible frontend scripts to reduce render-blocking time.
- **WordPress Bloat Removal:** Strips unnecessary emoji scripts, oEmbed overhead, XML-RPC links, and unused head tags.
- **Heartbeat & Database Hygiene:** Throttles WordPress Heartbeat API frequency and cleans/optimizes bloated transients, revisions, and database tables.

## Installation
1. Upload `wp-speed-vitals-guard.php` to `wp-content/plugins/wp-speed-vitals-guard/` (or upload via WordPress Admin).
2. Activate **WP Speed Vitals Guard** in **Plugins**.
3. Configure optimization toggles and run DB cleanup from the plugin settings screen.

## License
MIT License — Copyright (c) 2026 Tandle Saikiran.

## Author
**Tandle Saikiran** — [Portfolio](https://webzap.in/) · [LinkedIn](https://www.linkedin.com/in/tandlesaikiran/)
