# Using 007SEOGEO

[Project home](../README.md) · [中文指南](guide.zh-CN.md) · [Updates](updates.md) · [Troubleshooting](operations.md)

This guide covers 1.12.1. The admin menu is **凌凌漆 SEO + GEO**. The labels below match the Simplified Chinese interface.

For 1.9.7 and earlier, upload the new plugin ZIP once and replace the existing installation. Keep it active. On 1.9.8, we recommend a verified manual upload as well. From 1.9.8.1, use **Plugins → Installed Plugins → 检查更新** (Check for updates), then **Update now** when a newer stable version is available. Use Network Admin on multisite. Back up your database and files first.

## Reviewing a public response in 1.12.1

Open **公开页面复检**. Check the canonical declaration in HTML and any HTTP Link header separately. Expand crawler instructions to distinguish a global restriction from rules scoped to Googlebot, Baiduspider, Bingbot or Slurp. Use the robots.txt and sitemap option for path evidence. Search engine indexing still requires separate verification.

Select **对比手机与桌面 HTML** to compare server responses, up to one extra anonymous same-site request per page. A redirect, timeout or unclear freshness prevents a verified comparison. Inspect real devices separately. Check **内容核对** in the public URL scan for possible soft 404s, template issues and navigation that depends on interaction. Verify before editing.

Inspect lastmod dates in the sitemap details and nested JSON-LD in the structured data panel. Distinguish inquiry-only pages from purchasable products. Large image catalogs may need several WordPress scheduled runs or map requests before a complete snapshot is available. Recheck after a temporary 503.

## Paginated archives

Open **系统设置 → 公开输出 → 类型目录、分类与标签分页**. Paste the actual second page of a public type or term archive. Enter the real number of pages (2–100). Use this only for one primary listing with unique page content. Leave the tab open for the serial check. The first page must declare itself as canonical. Later pages must have no existing canonical, no indexing block and a verified rendering receipt.

Within 15 minutes confirm the archive, page range and any narrowly scoped handoff. Other ownership settings remain unchanged. Page two is checked again. Review the first, second, last and filtered pages after clearing relevant caches. Use **恢复默认** on the specific rule to undo. Repeated identical public samples do not establish cache freshness. The mobile comparison is in **核对结果 → 正文、图片与设备对照**.

## Catalogs, images and sharing

1. Run **公开网址检查** and sample a listing with **检查所选入口** or recheck individual URLs. Reopen the link report. A route requires actual anchors and recent samples. Check JavaScript-only links manually.
2. For a single primary list on a public page, use **系统设置 → 公开输出 → 动态目录分页**. Supply the post ID, the query key (for example catalog_page), and the verified last page. Preview page 2 and confirm. Optional title and description settings support numbering. Keep the last page current. Clear caches and recheck the first, second and last pages. The template must render the content and links. Remove the rule to revert. Native pagination and mixed filters stay unchanged.
3. Run the sitemap check and compare the public scan with XML. Only pages with conclusive evidence count toward coverage. Responsive variants may use different image URLs. Review missing alt attributes separately from intentionally empty thumbnails on named controls. Inspect referring pages for broken links even when the destination is excluded from the core sitemap.
4. Under **公开页面复检 → 批量核对分享标签**, enter 1–30 IDs. Keep the tab visible. Select completely missing groups after preview and confirm. The queue runs serially, supports pause and expires 30 minutes after starting. Check visitor caches separately. Each administrator can undo eligible grants from their last five batches. The ordinary inspection still accepts up to three IDs.

## Reading the audit

Run a new scan after upgrading. Select **标题结构建议 → 正文层级** to locate saved heading issues. A theme may supply H1. Starting the body with H2 is valid, as is returning from H4 to H2. Check rendered HTML for builder pages. Client-side changes still require a browser review.

Keep the report tab visible during public sampling. Expand visibility details to test the homepage and robots.txt. Check the sitemap to populate the subtype list. When reports exceed the memory budget, each segment contains up to 500 records. Filters, status counts and search apply to that segment. Duplicate checks still reference the full index. Full-site trends are unavailable in segmented mode.

A successful read can still have uncertain cache freshness. Review the tags and recheck after refreshing the cache. If another component emits a short description, edit its excerpt or template without switching ownership.

For an obsolete sitemap entry, paste the same-site URL or root-relative path. If no object matches, the plugin filters the exact query-free path from core post and taxonomy sitemaps. Remove the rule to restore eligibility. This does not change the HTTP response.

A local pass only covers stored content. Check the public status separately. A completed admin scan samples up to three same-site pages. Use public URL coverage for a broader sample. Links injected by client-side scripts need a browser check. Descriptions under 20 non-whitespace characters may trigger editorial advice.

Use `{页面标题} | {属性:Material}` with the exact public attribute label. Preview first. Missing or conflicting values are omitted. In sitemap settings, enter a permalink, post:ID or term:ID per line and confirm. Clearing the exclusions restores eligibility. These settings affect core post and taxonomy sitemaps only and do not set noindex. Sitemap checks sample up to three target pages.

| Menu | Purpose |
| --- | --- |
| 优化总览 | Check site progress and decide what to address next |
| SEO 优化 | Audit saved content, inspect public pages, make bulk edits and manage old URLs |
| GEO 优化 | Review evidence and prepare factual Q&A for one page |
| 系统设置 | Manage the homepage, field ownership, site identity, sitemaps and data retention |

## First run

1. Back up your database and plugin directory. Follow the [installation instructions](../README.md#install). Test on staging first. A private development site can run saved-content checks even when public inspection is unavailable.
2. Open **系统设置 → 公开输出**. Identify who owns the title, description, canonical, robots and structured data. Keep existing ownership until you have inspected a real page. **仅保存 · 不输出** means a value can be saved locally while another component controls the public tag.
3. Open **SEO 优化 → 公开页面复检**. Select **内容编号**, enter `0` for the homepage and choose **运行公开页面复检**. For posts, use the number after `post=` in the edit URL. Supply up to three IDs, such as `0,42,73`, or one full same-site URL.
4. Compare the plugin preview and actual response under **核对结果**. Check the final address in **页面证据**, the headers in **响应头** and the graph in **结构化数据**. An ordinary recheck records diagnostics and leaves field ownership unchanged.
5. Open **网站检查** and start a saved-content scan. Pausing lets the current batch finish. Review important pages first. Zero priority issues in this scan can coexist with issues in the public report.

A successful HTTP response tells you the page was accessible for that request. The plugin cannot verify a search engine's index or guarantee a ranking.

## Edit a page and verify the outcome

Suppose a course is titled *Night sky walk*. Its page explains the route, meeting time and weather policy.

- Open the SEO panel and try *Night sky walk | Route, meeting time and weather policy*. Use a description that the visible page supports. A dedicated SEO title can differ from the page heading.
- Switch **Google / 百度** and **桌面 / 手机** for desktop and mobile. Choose **查看全文** to inspect long text. The Baidu 32-character hint is an editing reference. Search platforms can rewrite the snippet.
- An optional focus phrase helps with editing. Review local suggestions for relevance. They do not report search volume or populate Meta Keywords automatically.
- Save the page. In a supported builder, save the canvas through the builder too. The SEO button only saves SEO fields. Recheck the same ID and confirm the expected tag and owner.
- If the homepage fields are read-only, follow the link to the static front page. Clearing an explicit value can reveal a template or fallback rather than an empty public tag.

## Internal links, images and structured data

**Links.** Save the source page, then open **内链建议 · 已保存正文**. A phrase such as *equipment checklist* may match an existing guide. Inspect the sentence, anchor and destination before applying a link. The shortlist is bounded. Use the site audit for incoming links and **内链与死链** for navigation, list, directory and body links. A page without body links can still be reachable.

**Images.** Check the image in the post as well as its Media Library entry. A deliberately decorative image can have an empty Alt value. Bulk filling targets supported images with missing attributes and preserves existing empty attributes.

**Schema.** Under **系统设置 → 主体与模块**, sample product fields and verify their source. Set templates by content type, directly assigned term and excluded IDs. Preview the matched range before confirming. Explicit page settings take precedence. Conflicting rules of the same specificity fall back to the original classification. Templates cannot enable disabled output or take over another component's graph.

Use only verifiable facts. An inquiry-only catalog may have no public offer. Leave unsupported prices, stock counts, reviews and author identities unset. Inspect the published graph again after saving.

## Sharing and verification

- In **分享与图片**, supply a public image when using Open Graph. Recheck the standard page. Open **分享卡片**, review eligible missing groups, select only what you want and confirm. For two or three eligible pages, preview the group together. You can disable groups individually. A fresh render receipt applies to that request only.
- Use **系统设置 → 站点地图** to inspect the core and detected third-party sitemap endpoints separately. Read the actual XML and redirect information. A working third-party map can coexist with a disabled core map.
- Under **首页与可见性**, enter only the public verification tag's `content` value from your own Baidu, Google or Bing account. Never paste a password, private token or someone else's verification code. The plugin checks the homepage output. Finish ownership verification at the platform.

## Bulk editing, migration and recovery

Start with one field on one staging page. Preview, cancel and check that nothing changed. Repeat, confirm and recheck the public URL. Undo the batch and compare the same URL again before doing a larger edit.

| Task | Workflow |
| --- | --- |
| Fill blank fields | Select 1–20 public items in **批量修改**. Use the fill-only mode and review the before/after values. |
| Migrate SEO metadata | **旧插件迁移** reads supported Yoast or Rank Math titles, descriptions, canonicals and index directives. Existing values, unsupported variables and complex directives can be skipped. The old plugin remains active. |
| Edit in a spreadsheet | **导入与导出** exports same-site UTF-8 CSV. Keep `id` and `url` first and remove unused columns. A file supports 500 data rows and 4 MiB. Select batches of 20. In overwrite mode, blank values can clear fields. |
| Transfer redirects | Use the site's JSON format, up to 20 records per batch. Route import adds new rules. Keep a separate full backup. |
| Recover editor changes | An administrator can open **SEO 修改历史与恢复**, compare current and previous values, select fields, preview and confirm. |
| Undo a batch | Open **搜索信息与批次历史**, select the batch and review its outcome. Later edits can prevent a field from being restored. |

### CSV example for two fields

Export your own file first and keep its real IDs and URLs. The following example shows the column order and how to quote a comma. It uses a placeholder site.

```csv
id,url,title,description
42,https://example.org/night-walk/,Night sky walk,"Route, meeting time and weather policy"
```

A file with 43 data rows needs three batch previews. Batch 3 contains the final three rows. Review each diff before confirming. Keep the untouched export for reference.

## GEO and published Q&A

Choose a page in **GEO 优化**. Read the evidence first. If the page already answers a question clearly, you can leave the Q&A section empty.

For the course above, a useful question might be *What happens in cloudy weather?* Find the published policy, identify any exceptions and confirm the date range. Avoid inventing a cancellation rule.

1. Open **编辑问答（选填）**. Enter up to three questions, verified answers, relevant conditions and public references where available.
2. Choose **保存草稿并预览**. This saves a per-user draft. The public body remains unchanged.
3. On an eligible published, non-password-protected page, a user with edit and publish capabilities can confirm the facts and choose **确认写入公开正文**. **This edits the live page body.**
4. Inspect the anonymous response. Later updates replace only an intact plugin-managed region. If the source changed, review it and preview again.
5. Use **撤回最近一次正文插入** to reverse an eligible insertion. If a human edited the region, compare WordPress revisions before deciding what to keep.

The checks report local evidence. They cannot tell you whether an AI system cited the page.

## Ongoing maintenance

- **公开网址检查** covers up to 2,000 content items and 1,000 terms per segment, plus the homepage and applicable type archives. Capture the findings before moving on. The next segment replaces the personal report. Duplicate and link comparisons are segment-specific.
- **主题与更新** groups matching primary phrases and surfaces older content. Review accuracy before changing an evergreen article.
- **网址维护** acts only when the old path returns 404. Use 301 for permanent moves, 302 or 307 for temporary moves, and 410 only for intentionally removed content with no replacement.
- A site administrator can enable **团队只读摘要** for selected roles. The dashboard summary does not grant site-wide editing or scanning privileges.

See [reports and troubleshooting](operations.md) for retention periods, stale data and recovery steps.
