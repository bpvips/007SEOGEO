# Reports, privacy and troubleshooting

[Home](../README.md) · [中文](operations.zh-CN.md) · [User guide](guide.md) · [Changelog](../CHANGELOG.md)

These instructions cover 1.22.0. The changelog describes product releases. The records below help you investigate a specific site or edit.

## After a UI update

If SEO output is paused, check [the migration guide](guide.md#switch-seo). Keep the old data until the public response and sitemap have been verified.

- Run a fresh public URL check to collect the new evidence. Filters are contextual. A missing property warning requires enough comparable samples and never implies that you should copy a value from another item.

- Check the [release digest](updates.md#checksum) before replacing an earlier preview with the same version number. Reload open admin pages.
- The activity button stores the motion preference under `local-search-seo-motion` in this browser. System reduced motion takes precedence. The globe pauses offscreen.
- Expand the observation beside a result for its evidence. A full-text control appears when a compact preview omits content. Optional verification fields can be collapsed.
- The site scan reflects saved, published content at scan time. It excludes layouts, archives and paginated URLs. A latest-posts homepage counts separately. Bulk editing filters current content and checks editing permissions on each result page. Sitemap totals may also include archives. Confirm any published change at the final public URL.

## Request and cache behavior

On a direct inspection, the administrator's request can carry a short-lived, signed X-LLQ-Observe header. WordPress can answer in an HTML comment in the page head. A matching receipt confirms that WordPress rendered the head for this specific request. The check does not add a query parameter, clear caches or change ownership.

- If the report shows a cache hit or an older receipt, refresh just that page and inspect its final URL again. A hit takes priority over a matching receipt.
- If neither headers nor a receipt establish freshness, check whether your proxy forwards X-LLQ-Observe, your theme calls wp_head and your HTML optimizer retains the comment. A Date header, zero Age or a second identical response alone cannot establish freshness.

Repeated inspections store bounded, site- and user-specific field digests for up to one hour. Archive previews expire after 15 minutes. They require direct same-site responses and signed fresh rendering evidence. If a proxy removes request headers, verify its configuration before retrying. Do not weaken transport checks.

Mobile comparison is optional. It records sample differences and response details. It only requests your own site. Image maps refresh in small scheduled steps or on map requests. A cold image map may temporarily return HTTP 503. Retry after the indicated interval. Deactivation removes scheduled image refreshes.

## Find the right record

| Question | WordPress screen | Scope and retention |
| --- | --- | --- |
| Sharing batches | 公开页面复检 → 批量检查分享标签 | 30 minutes to resume. Up to five undo batches per administrator per site. Changed grants are skipped. |
| What did the visitor receive? | SEO 优化 → 公开页面复检 | The current administrator's latest sample group, cached for one hour. Rechecking updates it. |
| Which URLs were sampled? | 网站检查 → 公开网址检查 | One hour from the start of the run. Pausing does not reset the clock. Restarting or moving to another segment replaces the report. |
| Which sitemap responded? | 系统设置 → 站点地图 | A separate one-hour diagnostic record. Check both the index and the sampled child maps. |
| Did priority issues change? | 网站检查 → 我的任务与趋势 | Up to 12 comparable snapshots and 200 marked pages per administrator. The cache lasts up to 30 days. Reports over 30,000 items do not create new trends. |
| Who edited a page's SEO fields? | SEO 修改历史与恢复 in the native editor | Administrators can inspect eligible public content. Up to 12 editor changes, each at most 64 KiB. No retroactive history. |
| Was a bulk change applied? | 批量修改 → 搜索信息与批次历史 | Applied batches and outcomes are stored in the database. An unconfirmed preview lasts up to 30 minutes. |
| Which paths returned 404? | 网址维护 → 404 记录 | Opt-in path totals and last occurrence. Cleanup targets paths not seen for more than 30 days. Old-path reminders use separate temporary records. |
| Where is a Q&A draft? | GEO 优化 → select a page | Drafts are per user. Publication records belong to the content. Published answers form part of the page body. |

WordPress transients can disappear early. Capture necessary redacted evidence before clearing caches or starting another segment. These reports are not a permanent audit trail or a full backup.

## I saved a new title but the public page still has the old one

1. Verify the page ID and the final URL. For a static front page, an editor override may take precedence over the fallback in homepage settings.
2. Open **系统设置 → 公开输出**. Check the owner of that field. Title, description, canonical, robots and Schema can have different owners.
3. Recheck the standard URL. Record the final address, tag count, values, source and time. Resolve an unexpected redirect before comparing fields.
4. If the source is uncertain, reproduce on staging. Keep the page and theme fixed and change one component at a time. Do not turn off several production components just to identify a source.
5. If an assigned component produces no output, look for an eligible recovery action. Read the page or site scope, select only the necessary fields and recheck afterwards.

## Interpret common results

| Symptom | What to check |
| --- | --- |
| HTML received, freshness unverified | Review `Age`, `Cache-Control`, `X-Cache` and `CF-Cache-Status`. A cache hit or missing origin signal limits what can be concluded. There is no need to disable site-wide caching to change the label. |
| Request failed or reached a login page | Use a signed-out window. Check passwords, maintenance mode, redirects, certificates and the server's ability to reach its own site. Keep access controls in place. |
| Public connection unavailable | Public probes need a public IPv4 address, a standard port and supported cURL features. A private, localhost, IPv6-only or nonstandard-port environment can prevent verification. Ask the host to check connectivity without disabling TLS checks. |
| A large page fails inspection | The HTML limit is 1 MiB. A chain is capped at four requests, each up to four seconds, with a shared 12-second budget for ordinary rechecks. Try a single page and inspect response size. |
| The editor cannot check the current draft | The editor has a 512 KiB body limit. Save and run a site check, then inspect the public output separately. |
| No sharing candidate | Open **分享卡片 · 本页** and check the reason for each format. Keep partial groups with their existing provider. Confirm the sharing owner, an eligible Open Graph image, and one self-referencing canonical. If a grant is paused, verify it again. [Follow the sharing steps](guide.md#sharing-and-verification). |
| Sharing verification passed while normal freshness is unknown | The dedicated sharing check uses its own request and receipt. Its result does not replace the ordinary sample. Other visitors or CDN locations may still receive an earlier response. |
| The core sitemap is off | Check site visibility, permalinks and third-party maps. One unavailable alias does not invalidate a working main index. |
| No body links point to this page | Check menus, directories and lists too. Unsampled pages and client-side rendering can limit the evidence. |
| Sources unverified | Check the cited passage and the statement it is supposed to support. Finding a URL does not validate every claim. |

## Local findings and sentence suggestions

Explanations use up to five local rule IDs and captions from the reviewed page. No applicable issue means that task is unavailable. A new segment requires a fresh confirmation and may incur a charge. When the editor cannot identify a unique source, check the selected excerpt. Copying a suggestion leaves the body unchanged. Verify meaning and exceptions before manual editing.

## Changes, recovery and privacy

**Review history.** Up to eight encrypted analysis summaries per administrator and page expire within 30 days. Clearing transient data may remove them sooner. After saving an adopted title or description, recheck the standard URL to compare it with public HTML. Run a new check after an output setting changes.

**Batch checks.** Verify public output after applying or undoing a batch. Results belong to the current administrator and last up to one hour. Check cache and response evidence before retrying. [Monitoring](guide.md#seo-operations) keeps a separate baseline. WP-Cron checks one page per hourly run. Low traffic can delay checks.

**Optional AI.** If the connection is enabled but the analysis panel is missing, select at least one task, save and reload the editor. Verify site management and editing permissions. Cross-page analysis adds only the selected candidates’ temporary references, names, focus phrases, summaries and link flags. Confirm the service, permissions, model and individual switches. Administrators with edit access review the excerpt before sending any analysis. Cached suggestions are encrypted and scoped to the site, user and inputs for up to 30 minutes. Failed attempts may count towards the daily analysis limit. The total is a request limit, not a currency budget. Disabling retains the key. Local deletion does not revoke a provider token. [AI guide](guide.md#ai-review)

**403.** Check capabilities, renew the login and reopen the form. **409 or expired preview.** Recheck current values, field ownership and batch history before generating a fresh preview. If another editor changed the page, compare their work before proceeding.

If scripts are slow, sensitive actions can open a separate confirmation page. When it says the action has not run, you can cancel. A one-use confirmation expires after five minutes. Sharing group and Schema rule previews last up to ten minutes.

If undo skips fields, check for later edits, locks, permissions or changes to publication status. If a Q&A region has changed, compare WordPress revisions and preserve manual edits.

- Editor analysis sends current input to the site's own backend. Public checks make anonymous requests to your site. Your host, proxy or CDN may log those requests.
- The plugin uses options, post and user metadata, transients and tables for scans, links, batches, redirects and 404 records. Reports and exports can reveal real paths and editorial information.
- The optional 404 table stores a path, its hash, a count and a last-seen timestamp. The plugin removes the query string before recording the path. The path itself may still contain sensitive information. Your server's access logs are separate.
- Deactivation retains data. Uninstall retains data by default. Opt into cleanup under **系统设置 → 卸载策略** before deletion only if you intend to remove site-specific plugin data. Published body content stays in place. Check each site separately on multisite.

## Report a reproducible problem

Include the plugin, WordPress and PHP versions, theme, editor, other SEO plugins, cache configuration, role, page type, steps, expected and observed outcomes, time and timezone. Share only a short redacted excerpt. Keep databases, credentials, cookies, nonces and customer content out of public reports. Use [GitHub Issues](https://github.com/bpvips/007SEOGEO/issues) for ordinary bugs and contact maintainers privately about sensitive security findings.

### Unresolved public findings

Per-site user metadata retains the administrator’s unresolved content IDs, timestamps and issue categories until verified resolution or an opt-in uninstall purge. Recent status summaries are cached for an hour for up to 2,000 pages. Cache expiry, redirects, fetch errors and uncertain freshness cannot establish resolution.
