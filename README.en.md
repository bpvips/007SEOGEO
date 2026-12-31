# 007SEOGEO

**Local SEO checks and evidence-based content editing for WordPress.** 007SEOGEO compares your saved settings with the HTML and response headers a visitor receives. It also lets editors prepare questions, answers, and supporting sources for a page.

[中文首页](README.md) · [Illustrated walkthrough in Chinese](docs/tutorial.zh-CN.md) · [Documentation](docs/README.md) · [Download the WordPress plugin](https://github.com/bpvips/007SEOGEO/releases/download/v2.0.0/007SEOGEO-2.0.0.zip) · [Release notes](https://github.com/bpvips/007SEOGEO/releases) · [GPL v3](LICENSE)

The WordPress admin interface is primarily in Simplified Chinese. Its menu is **凌凌漆 SEO + GEO**. The plugin directory and text domain remain `local-search-seo` so existing installations can upgrade in place.

## Why use 007SEOGEO?

You changed a page title, but visitors still see the old one. Before editing again, compare the **saved preview**, the **component responsible for the field**, and the **HTML returned to an anonymous request**. If a theme owns the title or the response might be cached, the next step is different.

![Site review dashboard and next actions on a sample WordPress installation](docs/images/1.12.2/overview.png)

*WordPress dashboard on an isolated test site. The figures illustrate this fixture only. Use a public recheck to see what visitors receive.*

| I want to… | Start here |
| --- | --- |
| Check a site without changing its settings | [First audit and user guide](docs/guide.md) |
| Decide if the plugin fits my site | [Strengths, trade-offs and examples](docs/why.md) |
| See what changed or upgrade safely | [Changelog](CHANGELOG.md) · [Upgrade and rollback](docs/updates.md) |
| Investigate a stale result or find an earlier change | [Reports, logs and troubleshooting](docs/operations.md) |
| Build or integrate the plugin | [Developer guide](docs/development.md) · [Contributing](CONTRIBUTING.md) |

## Install

1. Back up your site files and database. Test the upgrade on a staging site first.
2. From [Releases](https://github.com/bpvips/007SEOGEO/releases), download **007SEOGEO-2.0.0.zip** under Assets. GitHub's automatically generated source archives contain the whole repository.
3. In WordPress, open **Plugins → Add New Plugin → Upload Plugin**, select the installable ZIP, and activate it. To install from a checkout, copy only the [local-search-seo](local-search-seo) directory into `wp-content/plugins/`.
4. In **系统设置 → 公开输出**, check which component owns each SEO field. If another plugin or your theme already emits a tag, review the public output before changing its owner.

Requires WordPress 6.8 or newer and PHP 7.4 or newer. Enable DOM, mbstring and cURL for HTML inspection. Server-side public inspection requires a reachable same-site public IPv4 address on port 80 or 443. A public HTTPS URL is recommended. No AI account or external API key is required.

## A first check

Open **SEO 优化 → 公开页面复检**. Enter `0` for the homepage or select up to three public content IDs. Compare the saved preview with the measured title, description, canonical URL, robots directives, structured data and sharing tags. If the response does not establish freshness, the report keeps that uncertainty visible.

| Task | What you can do |
| --- | --- |
| Search appearance | Preview desktop and mobile results for Google and Baidu, inspect title length, and check which fields are delegated. Search engines may rewrite snippets. |
| Site checks | Review duplicate titles, headings, image descriptions, internal links, redirects, 404 records and sitemap output. |
| Structured data | Set conditional templates, check article and product details, and compare missing fields with published content. |
| Editing and recovery | Preview changes, review recent SEO field history, import or export UTF-8 CSV, and undo eligible batches. |
| GEO | Locate existing answers, units, contradictory statements and source references in saved or public text. Drafting up to three Q&A pairs remains optional. |

The plugin does not measure rankings or guarantee indexing, AI citations or recommendations.

## What changed in 2.0.0

Open a post to see the default title and description with their sources. Customize individual fields only when needed. In **GEO 优化**, check an existing page and use **定位原文** to find the relevant passage. A local match does not prove fact accuracy, indexing or an AI citation.

[Illustrated 2.0 walkthrough in Chinese](docs/start-2.0.zh-CN.md) · [Test coverage](docs/development.md#checks-200)

**Upgrading from a test build?** WordPress offers higher versions only. Back up first, upload the official ZIP from this release and replace the existing plugin without uninstalling. GitHub builds running 1.22.0 can check for an update from the Plugins screen.

Use one primary SEO plugin. When a recognized suite is active, 007SEOGEO pauses its overlapping metadata and sitemap adjustments. You can still audit and migrate. Preview and verify batches before manually deactivating the former plugin. [Migration guide](docs/guide.md#switch-seo)

Draft titles and descriptions for up to 20 pages. Check the excerpts, edit individual suggestions and confirm a preview before applying. Verify public tags after saving or reverting a batch. Monitor up to 12 pages in rotation and inspect local image files without AI. Visual Alt suggestions require a separate opt-in and a compatible model. Both new AI options and monitoring are off by default. [Operations guide](docs/guide.md#seo-operations) · [Screenshots](docs/ai.zh-CN.md#batch-ai)

## Data and updates

AI is off by default. Only an explicit, confirmed action sends data to the selected provider. Listing models and testing use your key. SEO analysis additionally sends the selected task instructions, reviewed page name, SEO fields, focus phrase and up to 3,200 characters of text. Issue explanations also send the displayed local rule IDs and names, up to five per page. Cross-page tasks also send temporary references, names, focus phrases, summaries and existing link status for the pages you select. Up to eight encrypted summaries per user and page expire within 30 days. The provider may charge fees. Keys and the 30-minute suggestion cache are encrypted. The daily analysis cap defaults to 20 attempts per site.

Public HTML checks go to your own site and may pass through your hosting provider or CDN. The plugin stores settings, metadata, review records, drafts and change history in WordPress. Review your site's privacy requirements before enabling 404 logging. Uninstall retains data by default. Optional cleanup preserves published page content.

For 1.9.7 and earlier, upload the new plugin ZIP once and replace the existing installation. Keep it active. On 1.9.8, we recommend a verified manual upload as well. From 1.9.8.1, use **Plugins → Installed Plugins → 检查更新** (Check for updates), then **Update now** when a newer stable version is available. Use Network Admin on multisite. Back up your database and files first. [Update source and privacy](docs/updates.md). WordPress checks GitHub Releases for this self-hosted plugin. Automatic installation stays under your control.

This release is distributed through GitHub. The separate WordPress.org build omits the GitHub updater. See [validation results and limits](docs/development.md#checks-1220). This GitHub package is separate from the directory distribution.

## Verify and build

Run these commands from the repository root with PHP, Python 3 and Node.js on your PATH.

```sh
python tests/verify.py
php tests/seo197-boundary.php
python tests/build-release.py 007SEOGEO-2.0.0.zip
```

[GitHub Actions](https://github.com/bpvips/007SEOGEO/actions/workflows/plugin-checks.yml) runs the syntax and offline checks on PHP 7.4 and 8.3. The build script creates a new archive and checks every packaged file against the source. Use a fresh output path. See [Contributing](CONTRIBUTING.md) for testing and review guidelines.

## Attribution

Parts of the metadata and excerpt logic are adapted from [Slim SEO 4.11.7](https://github.com/elightup/slim-seo/tree/2eb2e8e962ea6f4b025dc29e1f164940cd4ff945/src/MetaTags), Copyright (C) 2010–2025 Tran Ngoc Tuan Anh. See the [upstream notices](local-search-seo/readme.txt) and [license](LICENSE).
