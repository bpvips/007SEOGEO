=== 007SEOGEO ===
Contributors: bangboke
Tags: seo, structured data, sitemaps, internal links, geo
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: {version}
License: GPLv3
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Compare saved SEO settings with public HTML, review internal links, and check whether published answers include supporting sources.

== Description ==

007SEOGEO helps editors investigate differences between what they saved and what visitors actually receive. The administration interface is primarily in Simplified Chinese. This directory build uses the WordPress plugin update system.

= What can I check? =

* Scan published posts, pages and public content types in batches. Review duplicate titles, missing descriptions, heading order and image alt attributes.
* Compare the saved preview with anonymous responses from your own site. Inspect the actual title, description, canonical, robots directives, HTTP headers and JSON-LD. Review which component is expected to supply each field.
* Check rendered links from templates and product listings separately from links in saved post content. Public checks do not execute JavaScript.
* Inspect XML sitemap entries and exclude selected items from core post and taxonomy sitemaps without changing the indexing settings of those pages.
* Preview bulk metadata changes and undo eligible fields. Later manual edits are preserved.
* Review product facts and sources for generative engine optimization (GEO). Prepare up to three questions and answers per page and preview changes before inserting them into the post. Check the published result separately.

The plugin does not require a paid service or an AI account. It does not measure search rankings or guarantee indexing or citations.

= Data and requests =

Local analysis uses the site's own content. Public checks make anonymous requests to the site's public URLs. Completing an administrator-started scan can trigger a sample of up to three pages while the report is open. A hosting provider or CDN may process these requests. An uncertain cache status does not confirm that a change has taken effect. Public checks require cURL, a public IPv4 address and a supported HTTP or HTTPS port. Local checks can still run when public access is unavailable.

The site database stores settings, SEO fields, audit findings, link indexes, drafts, redirect rules and change history. Optional 404 logging records paths, counts and last-seen times. Review your privacy obligations before enabling it. Data is retained on uninstall by default. Administrators can choose cleanup before uninstalling. Published post content, including inserted answers, is preserved.

== Installation ==

1. Back up your database and files. Install the plugin and activate it in the Plugins screen. Use only one copy.
2. Open the plugin overview and review which component supplies each SEO field, especially if your theme or another plugin already prints search metadata.
3. Start a site check. Review the results and run a public check on a representative page before changing settings.
4. For full HTML analysis, enable the PHP DOM and mbstring extensions. For a rollback, restore the previous plugin files and, if necessary, the matching database backup.

== Frequently Asked Questions ==

= Why does a page pass locally but still have two descriptions? =

A theme or another plugin may also print a description. Check the public HTML, review the evidence and assign one component to the field. A check does not change the output owner.

= Does the plugin send content to an AI service? =

By default, checks and answer templates stay local. Public inspection reads pages on the same site. Optional AI analysis sends only the reviewed page fields and instructions described below after explicit confirmation.

== External services ==

AI access is disabled by default. In Settings > AI 接入 an administrator may opt in to Linglingqi (https://newapi.bpvips.com/, API https://newapi.bpvips.com/v1) or choose a trusted OpenAI-compatible HTTPS endpoint. Check your provider's terms, privacy practices and pricing before connecting. For a custom provider, consult that provider directly.

Text analysis (including batch) and image Alt requests have separate output limits. New configurations use the service default by omitting max_tokens. Older configurations retain 2,000 tokens for text and 256 for images until changed. Larger responses can cost more. The connection test and daily call limit are separate.

Only an explicit, confirmed action contacts the selected provider. GET /models sends the API key to list available model IDs. POST /chat/completions sends the key, model ID, fixed message "Reply with OK.", stream=false and max_tokens=16 to check for a text response. A test may incur charges. The service sees the server IP. Saving settings does not contact any model. Keys are encrypted in site options using WordPress security material. Disabling retains the configuration. Deleting it removes the stored key but does not revoke it at the provider.

Ten optional AI analysis features are individually off by default. An administrator who can edit the page may request title, description, focus phrase, search intent, content diagnosis, local issue explanations, sentence rewrites, extractive summaries, internal links or possible topic overlap. After confirmation, POST /chat/completions sends the key, model ID, instructions, generation parameters, page name, SEO title, description, focus phrase and up to 3,200 characters of reviewed body text to the chosen service. When issue explanations are selected, up to five local check codes and their labels are also sent. For internal links or overlap, the administrator must first select candidate pages. Only their temporary reference numbers, names, focus phrases, short summaries and existing link status are added. No candidate post ID or permalink is submitted. Long text can be reviewed one segment at a time. Rewrites are for comparison or copying only. Remove sensitive information before sending. Fees may apply. Suggestions require manual adoption and saving. The plugin caches encrypted suggestions for 30 minutes per user and page and records daily aggregate usage on this site. Up to eight encrypted analysis summaries and adoption records per user and page are cached for up to 30 days.

Bulk AI tasks are separate opt-ins. The selected provider receives one confirmed page at a time for title and description suggestions using the fields described above. Image suggestions require a model with vision support. After review and confirmation, each request sends a re-encoded small JPEG derived from local public media and a fixed instruction. The image request excludes the original file, source URL and page body. Avoid images containing private information. Each request may be billed and uses the shared daily limit. Optional scheduled page checks use this site's own URLs and do not invoke AI.

== Credits ==

The metadata and excerpt logic in includes/frontend.php and includes/excerpt.php adapts parts of Slim SEO 4.11.7, copyright (C) 2010-2025 Tran Ngoc Tuan Anh, under GPLv3. [Upstream source](https://github.com/elightup/slim-seo/tree/2eb2e8e962ea6f4b025dc29e1f164940cd4ff945/src/MetaTags). This is an independent derivative work. The full license is in LICENSE.txt.

== Changelog ==

= 2.0.0 =

* Start with an automatic search preview. Customize fields individually or return to defaults. Reuse native excerpts, public product attributes, taxonomy descriptions and site templates.
* Preview template presets before confirming them. Keep existing output ownership and avoid a duplicate title in supported block theme and canvas combinations.
* Review existing paragraphs, questions, tables and supported builder text without filling in an extra form. Compare saved passages to anonymous HTML. Retain existing answer drafts and undo protection.
* Distinguish search crawler access from model usage preferences. Optional AI summaries extract sentences from the reviewed excerpt and are off by default.

= 1.22.0 =
* Pause overlapping SEO output while another recognized SEO suite is active. Keep review and migration available. No automatic deactivation.
* Preview and migrate selected per-page fields from Yoast SEO, Rank Math, SEOPress or The SEO Framework without deleting the source. Recheck pages and sitemaps after switching.

= 1.21.1 =
* Choose the provider default (omit max_tokens) or a per-request output limit separately for SEO text and image suggestions. Existing connections keep the former limits. No automatic retries or partial suggestions.
* Includes the dashboard and report performance improvements from 1.21.0.

= 1.21.0 =
* Reduce memory use for dashboard heading checks and batch reads for visible audit rows.
* Limit redundant permalink lookups and prime database-backed public and internal link report parts in small batches. Keep the existing expiration and missing-data checks.

= 1.20.1 =
* Fix select-all, deselection and preview availability for batch AI. Show separate local and public findings, recent and historical heading checks and updated link paths.
* Clarify field ownership, evidence freshness, local previews and optional citations. No change to AI request contents or published metadata.

= 1.20.0 =
* Add separately enabled bulk title, description and image suggestions. Review data and confirm each operation before transmission. Preview and approve edits separately.
* Verify changes and reversals by batch, check local image resources and optionally monitor selected pages on this site.

= 1.19.0 =
* Group AI tools by editorial task. Clarify connection states, daily usage, reviewed input, suggestions and saving. AI remains opt-in.

= 1.18.0 =
* Review matching titles and descriptions across archives and individual pages. Separate template and content headings and find links to empty listings.
* Check article, organization and product details against public structured data. Compare property names among similar products in the same public category without copying values.

= 1.17.0 =
* Review titles, descriptions and canonical URLs on supported paginated archives. Check visitor tags again before enabling social cards.
* Align the content filters for bulk edits and site checks. Anonymous HTML checks can verify a request-specific, signed response from the site's own page head. Cache hits and insufficient evidence remain unverified.

= 1.16.0 =
* Repair link, schema template, verification tag and team permission submissions. Add opt-in internal links and topic comparison, factual consistency checks and a private review history.

= 1.15.0 =
* Optional local issue explanations, excerpt selection and side-by-side sentence suggestions. Locate or copy text for manual review.

= 1.14.0 =
* Opt in to individual AI analysis features with an input preview, per-site daily limit and manual adoption.

= 1.13.0 =
* Optional AI connection settings, model listing and a manual text response test. No site content is sent to the model.

= 1.12.2 =
* Refresh plugin branding, the overview, reporting surfaces and editor panels using local assets.
* Improve responsive navigation and feedback. A motion preference is stored locally in the browser.
* Simplify the checklists and settings. Expand a finding to see the full evidence.

= 1.12.1 =
* Verify paginated archives on demand using anonymous requests to the same site before confirming a scoped canonical rule.
* Compare successive public samples separately from freshness. Separate routine date evidence, disabled image sitemaps, empty terms and shared template issues.
* Scale site checks to the available PHP memory and retain progress if a page cannot be processed.

= 1.12.0 =
* Compare crawler directives, HTTP and HTML canonical links, and pagination in WordPress query blocks.
* Optionally compare mobile and desktop responses with one extra anonymous same-site request per page. Review possible soft 404s, content gaps and dates.
* Inspect nested structured data, local identifiers, article details, breadcrumbs and offer quality.
* Refresh image sitemaps in bounded batches using WordPress scheduled events and check image discovery and sitemap timestamps.

= 1.11.0 =
* Include observed links from paginated listings in path analysis. Allow administrators to preview and confirm a primary listing before changing pagination metadata.
* Compare sampled pages and images with image sitemaps. Separate sitemap exclusions from broken links and distinguish intentionally empty alt text on labelled controls.
* Check sharing metadata in small sequential requests for up to 30 pages. Preview changes and undo eligible fields.

= 1.10.0 =
* Improved admin input validation, database queries and author information.
* Prepared the directory distribution without a third-party updater.

= 1.9.9.2 =
* Reduced peak memory during scans and improved checks for skipped heading levels in saved and rendered content.

= 1.9.9.1 =
* Clarified cache status and added checks for short descriptions supplied by external components.

= 1.9.9 =
* Separated public output evidence from saved settings and editorial suggestions. Added controls for core sitemap exclusions.
