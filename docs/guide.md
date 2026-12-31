# Using 007SEOGEO

[Project home](../README.md) · [中文指南](guide.zh-CN.md) · [Screenshot walkthrough in Chinese](tutorial.zh-CN.md) · [Updates](updates.md) · [Troubleshooting](operations.md)

This guide covers **2.0.0**. The WordPress admin menu is **凌凌漆 SEO + GEO**. Labels in Chinese below match the controls in the plugin. Pick one published page that does not require a password. Start by checking who supplies each tag, what a visitor receives and how fresh the evidence is. Core SEO and GEO checks work without an AI account. [Optional AI analysis](#ai-review) is off by default.

| Menu | Common tasks |
| --- | --- |
| 优化总览 · Overview | [Install and run your first check](#first-run), test homepage access and select a priority task |
| SEO 优化 · SEO | [Read an audit](#reading-the-audit), [inspect public HTML](#reviewing-the-public-response), [edit content](#edit-a-page-and-verify-the-outcome), [make bulk edits](#bulk-editing-migration-and-recovery) or [fix old URLs](#old-urls-and-team-access) |
| SEO 优化 · After editing | [Draft in batches, verify public tags and monitor priority pages](#seo-operations) |
| AI 页面分析 · AI page analysis | [Compare selected pages](#ai-pages), check claims and [verify saved choices](#ai-history) |
| GEO 优化 · GEO | [Review facts, citations and questions](#geo-and-published-qa) for one page |
| 系统设置 · Settings | [Resolve output conflicts](#homepage-and-output-ownership), [configure structured data](#internal-links-images-and-structured-data), [review sitemaps](#sharing-and-verification), [check paginated listings](#paginated-archives) or [enable selected AI features](#ai-review) |

<a id="switch-seo"></a>

## Switching SEO plugins

Keep one primary SEO suite active for normal operation. When 007SEOGEO detects an active Yoast SEO, Rank Math, All in One SEO, SEOPress, The SEO Framework or Slim SEO, it pauses overlapping metadata, schema, social tags and sitemap changes. Existing protection for password-protected pages remains in place. No other plugin is disabled automatically. A warning identifies an active suite, not the source of a particular tag.

1. Back up your database, files and settings. Check representative pages and sitemap URLs first. Keep the old data. If you already deactivated the old plugin, you can inspect remaining metadata without reactivating it.
2. In **SEO 优化 → 批量修改 → 旧插件迁移**, choose the source. Yoast, Rank Math, SEOPress and The SEO Framework support eligible per-page titles, descriptions, on-site canonical URLs and standalone noindex. Verify shared Genesis keys manually. Templates, archive settings, redirects, social tags and schema require separate review.
3. For All in One SEO, Slim SEO or other sources, use the local CSV template under **导入与导出** or edit manually. Verify IDs and URLs. Do not upload another plugin's native export.
4. Preview 1–20 editable public entries per batch. Titles and descriptions are selected by default. Opt into canonical or noindex only after reviewing their effect. Confirm within 30 minutes. Check skipped fields. If the source or plugin environment changes, make a fresh preview.
5. Check the batch history before manually deactivating the former plugin in WordPress. Network activation affects other sites and requires a network administrator. Clear page caches. Check output routing, representative pages and sitemaps again. Manual delegation to themes or page builders stays in place.
6. Undo the batch if needed. Subsequent manual edits are protected. To revert the switch, reactivate the old suite, verify its output, and deactivate the unused one.

[Step-by-step screenshots in Chinese](guide.zh-CN.md#switch-seo)

## First run

1. Back up the database and plugin directory. Use a staging copy with WordPress 6.8+, PHP 7.4+, DOM, mbstring and cURL. Public checks require the server to reach its own public IPv4 address over port 80 or 443. A private development site can still run saved-content checks.
2. Open the [latest GitHub release](https://github.com/bpvips/007SEOGEO/releases/latest). Under **Assets**, download the plugin ZIP whose name starts with `007SEOGEO-` and compare it with its SHA-256 file. Skip the automatic source archives. In WordPress, use **Plugins → Add New Plugin → Upload Plugin**, select the ZIP, install and activate. Keep the `local-search-seo` directory name. For an upgrade, replace the installed plugin without uninstalling it first.
3. In **优化总览**, select **检查首页** to inspect homepage access and robots.txt. Open **系统设置 → 公开输出** to see who controls the title, description, canonical, robots and structured data. Keep existing ownership until you inspect a real page.
4. Under **SEO 优化 → 公开页面复检**, choose **内容编号**, enter `0` for the homepage and select **运行公开页面复检**. For posts, use the number after `post=` in the edit URL. Supply up to three actual IDs, such as `0,42,73`. To check a category or another URL, choose **本站网址** and enter one full same-site address.
5. Compare the plugin preview with the public response under **核对结果**. Check the final URL in **页面证据**, headers in **响应头** and the graph in **结构化数据**. An ordinary inspection records observations and preserves field ownership.
6. Open **网站检查** and select **开始检查** or **重新检查**. Pausing lets the current batch finish. Review important pages first. An empty priority list can coexist with problems in the public response.

### Optional quick setup

Open **优化总览 → 快速配置**. Choose a person or organization and enter only verifiable public details. Review existing structured data before enabling JSON-LD or breadcrumb output. You can skip the optional page-specific author or product brand. Select **预览改动** and review the affected scope. Within 30 minutes confirm with **确认保存**. Recheck the homepage and any pages you changed. The latest setup receipt supports undo for 24 hours if the relevant records, permissions and pages still match.

### Updates and presentation

If you run the GitHub edition at 1.9.7 or earlier, upload the new plugin ZIP once and replace the existing installation. Keep it active. On 1.9.8, we recommend a verified manual upload as well. From 1.9.8.1, use **Plugins → Installed Plugins → 检查更新** (Check for updates), then **Update now** when a newer stable version is available. Use Network Admin on multisite. Back up your database and files first. The WordPress.org edition uses the core directory channel. See [updates and rollback](updates.md).

The waveform button in the plugin header toggles motion for this browser. System reduced-motion preferences take priority.

## Homepage and output ownership

- In **系统设置 → 首页与可见性**, check the title and description. **固定首页编辑器** indicates that the static front page supplies a field. Follow **编辑固定首页** to change it. A fallback value only takes effect once that override is empty. **自动生成** identifies a default. Clearing a custom value may reveal generated text.
- Save with **保存首页设置**, inspect the saved values and choose **复检首页** to open the public check. If the output looks old, verify the final URL, collection time and owner, refresh the affected cache, then recheck. **更改全站索引设置** changes the whole site's reading preference.
- When two descriptions appear, inspect both values and origins. To keep the theme or another plugin, use **系统设置 → 公开输出 → 交给其他组件输出** and select only **页面描述**. This suspends this plugin's description output site-wide. To retain this plugin's output, adjust the duplicate source instead. When attribution is uncertain, investigate on staging first. Recheck a post, the homepage and another content type.
- **仅保存 · 不输出** tells you a local value can be saved while the active owner controls the public tag. An enabled JSON-LD or `dateUpdate` switch can still be delegated. When current, verified standard-page evidence supports restoration, **恢复由本站插件输出** offers eligible fields. Review the site-wide impact before **确认恢复并复检**. Stale evidence, another SEO provider, or an existing tag may prevent a handoff.
- For type-wide defaults, use **公开输出 → 搜索标题与描述模板**. Select the type, enter a pattern, then choose **预览实际页面** to review up to three examples. **确认应用到此类型** changes eligible current and future pages. It leaves the homepage, manual values and fields assigned to another provider alone. Clear both template fields and confirm to disable a type's template.

## Reading the audit

**Read the scope before comparing counts.** The scan counts published, publicly viewable content without passwords and excludes layout templates. It counts a latest-posts homepage separately. Archive and pagination URLs are outside this count. An XML sitemap can include additional URLs. A zero task count only covers priority rules from the displayed scan. Open **检查范围与规则** for details and **公开网址检查** to check public URLs.

Run a new scan after upgrading. Select **正文标题层级** to locate saved heading issues. A theme may supply H1. Starting the body with H2 is valid, as is returning from H4 to H2. Check rendered HTML for builder pages. Client-side changes still require a browser review.

Keep the report tab visible during public sampling. Expand visibility details to test the homepage and robots.txt. Check the sitemap to populate the subtype list. When reports exceed the memory budget, each segment contains up to 500 records. Filters, status counts and search apply to that segment. Duplicate checks still reference the full index. Full-site trends are unavailable in segmented mode.

For a direct anonymous inspection, WordPress can return a signed receipt in the page head. It confirms that WordPress rendered the head for that request. Other visitors may still get cached copies. A cache hit or an older receipt cannot prove a new render. Read the response headers and [troubleshooting steps](operations.md) if freshness remains unknown. If another component emits a short description, edit its excerpt or template without switching ownership.

For an obsolete sitemap entry, paste the same-site URL or root-relative path. If no object matches, the plugin filters the exact query-free path from core post and taxonomy sitemaps. Remove the rule to restore eligibility. This does not change the HTTP response.

A local pass only covers stored content. Check the public status separately. A completed admin scan samples up to three same-site pages. Use public URL coverage for a broader sample. Links injected by client-side scripts need a browser check. Descriptions under 20 non-whitespace characters may trigger editorial advice.

Filter by status or rule under **检查结果**. Use **更多筛选** for other criteria. Choose the page title or **查看详情** for the evidence. **单页复查** checks saved content again. Use the separate anonymous inspection to verify the theme or builder output.

The SEO and GEO indicators in supported WordPress lists lead to different checks. Review the reason and sample date. Unavailable, protected and unverified results require separate handling. Media Library indicators concern image text.

<a id="public-comparison"></a>

### Compare public pages in the current report

Run **SEO 优化 → 网站检查 → 公开网址检查** again after upgrading. Earlier reports may lack the new evidence. Recheck a single URL after editing, then rerun the relevant segment to refresh its comparisons.

- **内容与归档重复** groups matching public titles or descriptions from distinct content and archive URLs. Open the group and check each field’s output owner. Give a guide a specific subject and its archive a clear browsing purpose. Later pages of one listing do not count as separate subjects. A single inspection can also show **内容与归档标题相同** when the current page matches an eligible title sample from the last hour.
- **主标题与层级** shows heading locations and examples. Check whether a template and a builder each supply the same H1. Verify both in a visitor window before removing a heading. Recognized table-of-contents sidebars are assessed separately from the article outline. The HTML check cannot compute CSS visibility. Open **归档模板线索** for repeated archive headings or similar card structures and check the shared template before editing individual entries.
- **商品属性待核对** compares verified product pages of the same post type directly assigned to the same public hierarchical term. Excluding the current item, a property must have a value on **at least four other products** and on **at least 80% of the other eligible samples**. It checks up to four direct terms per product and reports up to four properties per term. Redirects, noindex responses, alternate canonicals, variants and ambiguous product graphs do not establish a comparable sample. Open **查看同类示例**, then verify applicability, visible specifications and the mapping of `additionalProperty`. Never copy another product’s values. If the description mainly repeats the product name, add a verified use case or distinguishing feature.
- **空分类入口** appears under **内链与死链**. Use **开始查死链** to sample additional linked destinations. A reachable archive can show an empty state. Check template filters and caches. A direct count of zero in WordPress may still leave useful child terms, dynamic listings or custom content. Check the source links before considering a redirect or sitemap exclusion.

## Reviewing the public response

Open **公开页面复检**. Check the canonical declaration in HTML and any HTTP Link header separately. Expand crawler instructions to distinguish a global restriction from rules scoped to Googlebot, Baiduspider, Bingbot or Slurp. Use the robots.txt and sitemap option for path evidence. Search engine indexing still requires separate verification.

Select **对比手机与桌面 HTML** to compare server responses, up to one extra anonymous same-site request per page. A redirect, timeout or unclear freshness prevents a verified comparison. Inspect real devices separately. Check **内容核对** in the public URL scan for possible soft 404s, template issues and navigation that depends on interaction. Verify before editing.

Inspect lastmod dates in the sitemap details and nested JSON-LD in the structured data panel. Distinguish inquiry-only pages from purchasable products. Large image catalogs may need several WordPress scheduled runs or map requests before a complete snapshot is available. Recheck after a temporary 503.

Choose extra checks only when needed. Enabling **核对 robots.txt 和站点地图** can add up to 14 requests per batch. **抽查规范网址和内链** can add up to five. The form shows the request budget when an option is selected. Open **复检记录** for recent public title samples.

| Observation | Next step |
| --- | --- |
| 站内通过 · Saved content passed | Check the public status separately, especially when changing a theme. |
| 已读取 · 时效未验证 · HTML read, freshness unknown | Inspect the tags and cache headers. Refresh affected caches and retest before claiming a fix. |
| 本次未发现 · No tag found | Verify that the request reached the intended page, then check switches and ownership. |
| Several JSON-LD blocks | Inspect overlapping entities and conflicting facts. Distinct entities may coexist. |
| HTTP 200 with an error-like body | Check for an intentionally short page, a JavaScript-rendered listing or a soft 404 before editing. |

A successful HTTP response confirms access on that request. Search engines make their own decisions on indexing and ranking.

## Edit a page and verify the outcome

Suppose a course is titled *Night sky walk*. Its page explains the route, meeting time and weather policy.

- Open the SEO panel and try *Night sky walk | Route, meeting time and weather policy*. Use a description that the visible page supports. A dedicated SEO title can differ from the page heading.
- Switch **Google / 百度** and **桌面 / 手机** for desktop and mobile. Choose **查看全文** when the preview is clipped. The compact Baidu view also offers the expanded URL. The Baidu 32-character hint is an editing reference. Search platforms can rewrite the snippet.
- An optional focus phrase helps with editing. Review local suggestions for relevance. They do not report search volume or populate Meta Keywords automatically.
- Save the page. In a supported builder, save the canvas through the builder too. The SEO button only saves SEO fields. Recheck the same ID and confirm the expected tag and owner.
- If the homepage fields are read-only, follow the link to the static front page. Clearing an explicit value can reveal a template or fallback rather than an empty public tag.

Reserve a custom canonical for genuinely equivalent content. Use the default on distinct pages. A noindex request is a search preference. Protect private content with appropriate access controls.

## Internal links, images and structured data

**Links.** Save the source page, then open **内链建议 · 已保存正文**. A phrase such as *equipment checklist* may match an existing guide. Inspect the sentence, anchor and destination before applying a link. This local shortlist is bounded. For a separate comparison with other pages, see [optional AI link suggestions](#ai-pages). Use the site audit for incoming links and **内链与死链** for navigation, list, directory and body links. A page without body links can still be reachable.

**Images.** Check the image in the post as well as its Media Library entry. A deliberately decorative image can have an empty Alt value. Bulk filling targets supported images with missing attributes and preserves existing empty attributes.

**Schema.** Under **系统设置 → 主体与模块 → 内容类型与商品字段映射**, expand the product fields and choose **试读并推荐字段**. Verify each source before saving. Switch to **结构化数据模板** in the same settings group. Set templates by content type, directly assigned term and excluded IDs. Preview the matched range before confirming. Explicit page settings take precedence. Conflicting rules of the same specificity fall back to the original classification. Templates cannot enable disabled output or take over another component's graph.

Expand **可选的结构化资料** in the individual inspection. A declared `@id` may lack a matching name or image URL in the current HTML. The plugin checks across JSON-LD scripts on the same page without fetching external references. With confirmed local output and edit access, use **核对文章署名** or **核对本页结构化资料** to open the editor. Use the real public byline. A publisher is not necessarily the author. For a linked organization on the homepage, check the official logo under **核对机构、标志与导航**. For external, mixed or uncertain output, use **核对结构化数据分工** to identify the provider first.

Use only verifiable facts. An inquiry-only catalog may have no public offer. Leave unsupported prices, stock counts, reviews and author identities unset. Inspect the published graph again after saving.

In the description template for a product type, try `{页面标题} | {属性:Material}` with the exact public attribute label. Preview first. Missing or conflicting attributes are omitted. In **系统设置 → 机构资料**, save organization and navigation settings separately from the GEO brand record. Include public sources where possible.

<a id="ai-review"></a>

## Optional AI analysis for one page

For a first trial, enable just **标题建议** (title suggestions). Opening a post, previewing the excerpt and saving settings do not call the model. Site checks, public inspections and GEO answer editing work independently.

### Choose which features to enable

1. As an administrator, open **凌凌漆 SEO + GEO → 系统设置 → AI 接入** over HTTPS. Turn on the main switch and find **服务与模型**. Keep the default Linglingqi endpoint `https://newapi.bpvips.com/v1` or choose **自定义接口** and enter the HTTPS base URL of a trusted OpenAI-compatible provider. Custom endpoints need public IPv4, port 443 and Chat Completions support. A bare origin gets `/v1`. Include the complete path if the provider uses another prefix.
2. Enter your API key without the Bearer prefix. Confirm the destination before choosing **读取模型** to retrieve model IDs, or enter an ID manually. The optional **测试连接** sends a fixed test message with generation parameters and may incur charges. A text response confirms connectivity. The model must also support the structured responses required for analysis. The key status **已加密保存** means a key is stored. **本次测试通过** indicates a successful test in the current form.
3. Under **优化功能**, choose tasks for search snippets (**搜索展示**), content review (**内容优化**) or page relationships (**页面关联**). **添加常用三项** adds title, description and content diagnosis without clearing other choices. **清空选择** clears the checkboxes. **放弃更改** restores the last saved settings.
4. Set the daily limit under **今日用量**, then select **保存设置**. Fresh installations start with the main switch and all nine single-page tasks and both batch switches off. An upgrade preserves the existing choices and daily limit. If the main switch is on but no single-page task is selected, eligible administrators see **选择功能** on the editing or audit screen. Enable at least one task, save and refresh the original page.

[See the illustrated examples in Chinese](ai.zh-CN.md).

| Task | What you can do |
| --- | --- |
| 标题建议 and 描述建议 | Compare up to three candidates per field. Choose one to fill the corresponding SEO title or description |
| 关键词推荐 | Pick one of up to eight candidates as the focus phrase. Suggestions have no measured search volume and do not populate legacy Meta Keywords |
| 搜索意图 | Read the explanation and optionally apply the suggested reader intent |
| 内容诊断 | Review up to five findings about the excerpt, each with a quotation and a suggestion |
| 问题解读 | Understand up to five local checks and see what to verify next |
| 正文改写 | Compare up to three original passages with suggested rewrites and the reasons for each edit |
| 智能内链 | Locate up to three proposed anchor phrases and review their intended destinations |
| 主题重叠 | Review up to three pages that may address the same reader need and consider how to distinguish them |

### Review the exact input and apply a suggestion

1. Use an account with both site administration and permission to edit the post. Once configured, **选择内容** opens a menu of available WordPress content lists. Pick a page and open **AI 页面分析** in a supported native editor or compatible builder SEO panel. A single record under **SEO 优化 → 网站检查 → 查看详情** offers read-only suggestions. Private, password-protected and unsupported content is excluded.
2. Choose one or more tasks under **选择任务** and inspect **本次发送内容**. The source is the **saved page**. Unsaved editor or builder changes are not included automatically. Save and select **重新读取本站** to refresh the sample, or revise just the excerpt for this request. You can supply an excerpt for an empty draft.
3. For long posts, use **正文分段** to review one segment at a time. Switching segments reads data locally and may replace manual edits to the excerpt. Each analysis sends only the current excerpt of 1–3,200 plain-text characters and requires separate confirmation. If the raw post body exceeds 512 KiB, paste a passage manually.
4. **Review all fields even for a title-only request.** The provider receives the page name, search title, page description, focus phrase, reviewed excerpt, task instructions, model ID and generation settings. Selecting **问题解读** also includes the codes and names of the local checks listed in the preview. Other tasks omit that list. The two [cross-page tasks](#ai-pages) also require you to select which candidate summaries may be sent. Requests use your API key and expose the server IP to the provider. The plugin attempts to mask common contact details, URLs and keys. Remove sensitive material yourself or cancel if you cannot remove it. If the title or description is handled elsewhere, use **查看输出分工** to identify where to edit it. Check the provider's data policy, destination, model and usage estimate before selecting **发送并分析** and confirming.
5. Use the shortcuts above **分析建议** to navigate three or more result groups. For a title, description, focus phrase or reader intent, **采用** fills the editor field. **待保存** means the change is pending. Click **已填入 · 还原** or the field's restore button to undo it before saving. If a field has since changed, check the current value first.
6. Save or update the post in WordPress, or choose **保存 SEO 设置** in the builder and save the canvas separately. Recheck the public URL. Existing output ownership still applies.

### Explain a finding or revise a passage

**Choose 问题解读 to understand a local check.** For example, if the heading hierarchy needs review, read **本站检查** (the local finding), **AI 解读** (the interpretation) and **下一步** (the suggested next step). Check whether the post jumps from H2 to H4. The model can explain the listed checks, but a public inspection is still needed to verify what the theme served.

Checks cover the saved page, so the issue may lie outside the selected segment or text you edited in the excerpt. Local examples include title and description issues, priority page settings, heading order, image Alt attributes and repeated paragraphs. A completed, current site audit without pending changes can add shared descriptions and missing inbound body links for priority pages. Use the site audit to inspect groups of pages with duplicate titles. Explanations are unavailable if the raw post body exceeds 512 KiB, a related field exceeds its size limit or no checks qualify. Review the remaining selection before sending.

**Choose 正文改写 to compare wording.** Review the original, suggested replacement and reason. **定位原句** tries to locate the original text in your editor. In read-only audit details, or when a unique match is unavailable in the editor, the plugin selects text in the reviewed excerpt. If a diagnostic quotation appears more than once, check the context of the first match.

Use **复制建议** to copy a suggestion, then paste and save it yourself. If the browser blocks clipboard access, copy the selected text manually. For pasted text, use the editor's own undo or revisions. The plugin never replaces or publishes the body automatically. A rewrite requires a unique match in the excerpt. A detected change in numbers or units rejects the response. Verify facts, conditions, negations and exceptions yourself. Passing validation cannot guarantee factual accuracy.

### Check facts before using a suggestion

Suppose the excerpt says “The trial lasts 7 days for business accounts only. It does not renew automatically.” A suggestion promising a free 30-day trial for everyone or automatic renewal would change the offer. For titles and descriptions, the plugin checks the page name and reviewed excerpt. The old SEO fields and focus phrase alone cannot substantiate a claim. For a rewrite, it compares the proposed wording with the quoted sentence.

Local rules look for changes involving common English and Chinese expressions of quantities, units, model numbers, eligibility, negation, promotions and certifications. A detected discrepancy can reject the whole response. That request can still incur a charge. Check whether the selected segment includes the relevant evidence before trying again. The rules can miss changes in meaning and can reject legitimate paraphrases. Verify claims, conditions and exceptions yourself.

<a id="ai-pages"></a>

### Compare selected pages

1. Enable **智能内链** or **主题重叠** under **系统设置 → AI 接入** and save. In **AI 页面分析**, select the task for this request. Selecting both uses the same set of candidates.
2. The site first finds up to **six** relevant public pages you can edit. Under **选择对照页面**, review each page name, focus phrase, summary and whether the saved body already links to it. Pages with existing links remain available for topic comparisons. Search visibility, content size and the available text can limit the shortlist.
3. Tick the pages you approve. Review the excerpt and confirm the request. The provider receives the selected candidates’ temporary sequence numbers, names, focus phrases, summaries and link status. Actual candidate WordPress IDs and permalinks stay on your site. No candidate records are sent for other tasks. If the source or candidates changed, refresh the preview and review your selection again.
4. **Internal links** require at least one destination with no detected link in the saved body. For example, if a night walk page mentions an equipment checklist, review the suggested guide and the phrase in context. Use **定位原句** to locate the anchor and **复制网址** to copy the URL. The anchor must occur exactly once in the reviewed excerpt.
5. **Topic overlap** can help separate a page about scheduling a night walk from a page about preparing equipment. The comparison covers the selected candidates only. It cannot establish competition in search rankings. Analysis does not insert links, merge or delete pages, or set redirects. Either task can return no suggestions.

For a published page in the native editor, save any current edits before using **检查目标并预览内链**. Review the existing link tool’s preview in a new window. Applying it requires separate confirmation. If the page is locked, the destination cannot be verified or the paragraph is unsuitable, edit manually instead. Check the public page afterwards, since template links or scripts can differ from the saved body.

<a id="ai-history"></a>

### Verify what you adopted

Expand **我的优化记录** at the top of **AI 页面分析**. **管理功能** takes you back to settings. A new successful analysis creates an entry. Reusing cached suggestions does not add another entry. The encrypted local history holds up to **eight entries per administrator and page on this site**, for up to **30 days**. It may disappear sooner if storage limits are reached or the cache is cleared. It includes field suggestions, short notes, reported usage and save status. The history does not store the raw body, full model conversation or API key.

- **未记录采用** means no save has been linked to that suggestion. Clicking **采用** only fills the form. Save a changed, matching field value in WordPress or use **保存 SEO 设置** in the builder. Restoring the old value, editing a proposed value or manually pasting text may leave no matching adoption.
- Focus phrases and intent are checked against the saved fields only. Later changes are shown separately. This record does not undo edits. Check manually pasted copy and links in the original editor or revisions.
- After saving a title or description, choose **前往公开复检** or inspect the page by ID. Reopen the history. Matching requires a subsequent, verified standard-page sample from the past hour at that exact URL with no redirects. A missing tag, duplicate tags, mismatched text or unverified response calls for reviewing field ownership and cache state. A public match confirms that response only. It does not establish indexing or a ranking improvement.

### Usage, caching and disabling AI

- The default daily limit is **20 analyses** across the site. Choose 1–500 per site-local calendar day. Selecting multiple tasks in a single analysis uses at most one model call. Model listing and connection tests do not use this allowance. The plugin reserves a slot before dispatch, so failed requests and timeouts can count. The input estimate excludes system instructions. Choose the provider default or a per-request [output token limit](#output-tokens). **今日用量** shows remaining analyses against the saved limit, reported usage and calls with missing usage. Check the provider's bill for actual costs.
- Encrypted results can be reused for up to 30 minutes for the same user, page, configuration, segment, excerpt, selected candidates and tasks. Switching segments, changing the shortlist or a change in local findings can lead to a new call. **优先读取缓存** checks for a matching result first. A cache hit uses no allowance, even when the daily limit has been reached. If it expires, confirming can send a new request. **重新分析** explicitly bypasses the cache and may incur another charge. Reload the saved sample if the page or configuration changed.
- Turn off individual tasks and save to keep the others. Turning off the main switch and selecting **保存并停用** retains your saved connection and preferences. The key is encrypted locally. Changing provider, endpoint or WordPress security keys may require re-entry. **删除密钥与配置** removes the local connection and resets the choices and limit. To revoke the key, use the provider's console. See the [AI guide in Chinese](ai.zh-CN.md).

## Sharing and verification

1. Inspect the standard page by ID. Expand **分享卡片 · 本页** to see Open Graph and X Card separately. A partial group stays with its current provider. The plugin offers to supply only a completely absent group. A single canonical pointing to the current page is required.
2. Use **编辑本页分享资料** or **默认分享图与分工** when the report asks for an image or a change in responsibility. Open Graph needs a public image. Blank copy can fall back to the local search preview, so check the actual text if another component handles search tags.
3. For an eligible verified page, select the group and choose **确认开启并复检**. If freshness is unknown and **验证并推荐分享标签** appears, use it for a separate render check. Review the preview within 10 minutes and select **确认开启所选标签并验证**. This check does not change the original visitor sample.
4. For two or three eligible pages use **预览分享标签** and review the proposed groups together. Verify the public page again. Each group can be disabled separately. Sharing approval preserves title, description and canonical ownership.

- Use **系统设置 → 站点地图** to inspect the core and detected third-party sitemap endpoints separately. Read the actual XML and redirect information. A working third-party map can coexist with a disabled core map.
- Under **首页与可见性 → 站点验证标签（选填）**, enter only the public verification tag's `content` value from your own Baidu, Google or Bing account. Never paste a password, private token or someone else's verification code. Use **复检已保存的标签** to check saved values. Saving a blank field removes its local verification tag. Finish ownership verification at the platform.

**Sitemap exclusions.** In **站点地图 → WordPress 核心地图排除设置**, select a post type or taxonomy, or enter one permalink, root-relative path, `post:42` or `term:17` per line, up to 100 lines. Save after confirming the scope. Remove the rule to restore eligibility. These settings affect WordPress core post and taxonomy sitemaps only and do not change HTTP responses or noindex. Sitemap checks sample up to three target pages.

**Image coverage.** Run the sitemap check and compare the public scan with XML. Only pages with conclusive evidence count toward coverage. Responsive variants may use different image URLs. Review missing alt attributes separately from intentionally empty thumbnails on named controls. Inspect referring pages for broken links even when the destination is excluded from the core sitemap.

**Sharing in batches.** Under **公开页面复检 → 批量检查分享标签**, enter 1–30 IDs (home is 0), or use **填入最近复检的 … 页** if available. Choose **检查并预览**. Keep the tab visible. Select completely missing groups after preview and choose **确认开启所选并复检**. The queue runs serially, supports pause and expires 30 minutes after starting. Check visitor caches separately. Each administrator can undo eligible grants from their last five batches. The ordinary inspection still accepts up to three IDs. Use **撤回本批** to reverse an eligible batch.

## Read the evidence before editing

The local count covers saved content. Review the public report separately. Open the H1 filter to distinguish recent findings from older observations that need checking again. A preview matching the public tag does not establish its source. Edit external fields in the theme, builder or SEO plugin responsible. A blank manual field may already have an automatically generated value.

<a id="output-tokens"></a>

## Configure AI output length

In **系统设置 → AI 接入 → 今日用量 → 单次输出 Token**, select **跟随模型** (provider default) or **自定义** (positive integer) for SEO text and image Alt suggestions separately. Save, then reload any open analysis or batch previews. The text setting applies per page, including each request in a batch.

The provider default omits the max_tokens parameter. Model context, provider defaults, billing, response validation, transport size and timeouts still apply. An incomplete reply is rejected without an automatic retry. Review the excerpt or change the setting before trying again.

For upgrades, an existing connection starts at 2,000 tokens for text and 256 for images. New configurations start with the provider default. This does not affect the 3,200-character excerpt, daily request allowance or the 16-token connection probe.

[Desktop example](images/1.21.1/custom-1440.png) · [Mobile example](images/1.21.1/model-390.png)

<a id="seo-operations"></a>

## Batch drafts, public verification and monitoring

To check a recent change, start with **批次公开验收**. To watch for later changes, use **重点页监测**. Both work without AI, including after manual bulk edits.

### Optional AI drafts

An administrator with edit access to the selected pages must enable AI, configure the service, key and model, then choose the relevant switches under **系统设置 → AI 接入 → 批量操作**. Both switches default to off.

- **批量优化** requires at least one of **标题建议** and **描述建议**. In **SEO 优化 → 批量修改 → 搜索信息**, select 1–20 published, public, editable items. Expand **AI 批量优化**. The default fills fields without a manual value. Choose **预览发送内容** to review each page name, saved SEO title and description, focus phrase and up to 3,200 characters of text. Edit the excerpt or deselect the page before **确认发送并分析**. Review, edit and select individual fields, then choose **预览选中修改**. Use [single-page analysis](#ai-review) for other passages, content diagnosis or link suggestions.
- **图片说明** uses the same configured model. It must accept image input. Under **SEO 优化 → 批量修改 → 图片说明**, select up to 20 eligible images missing an Alt attribute. Existing empty attributes are left alone. Inspect the local thumbnails for sensitive details. Confirm within ten minutes to send the compressed JPEG previews and a fixed instruction to the selected provider. Original files, filenames, URLs and article text stay local. Check the proposed Chinese descriptions, choose **填入说明**, edit the wording and select **预览图片修改**. This edits the saved page body only. Manual entry works without AI.

All AI tasks share a daily site limit of 20 attempts by default, adjustable from 1 to 500. A new request counts once per page or image, including possible timeouts. Requests run in sequence. Pausing stops future requests only. Keep the tab open to preserve unsaved candidates. Both paths require a separate diff review and **确认应用这批修改** within 30 minutes. Use **批次历史** to review or undo eligible fields. Later manual changes are protected.

### Verify a batch after applying or undoing it

1. Open **SEO 优化 → 批量修改 → 搜索信息 → 批次历史 → 查看批次**. Expand **批次公开验收** or **撤回后公开验收**, then select **开始验收**.
2. Compare expected values with actual anonymous responses, counts and timestamps. Only supported search tags written or reverted by this batch qualify. Check body text, images and links separately. This check preserves ownership and the ordinary inspection report.
3. For **未生效**, check caches and ownership. Investigate competing outputs for **输出冲突**. Check the provider for **外部负责**. Redirects, request errors and uncertain freshness require another check. Older batches without write markers or later changes in access, content or configuration may invalidate the comparison. Inspect the current page directly in that case.
4. Pause, reload progress, continue or retry unresolved pages. Temporary results are private to the administrator for up to one hour.

### Watch priority pages

Under **SEO 优化 → 网站检查 → 重点页监测**, enter 1–12 unique public, editable content IDs. Use 0 for the homepage. Exclude private, draft, password-protected and template items. Confirm the selection with **保存并启用监测**. Monitoring defaults to off. The first check is due after about a minute. WP-Cron then checks **one page per hour** in rotation. Six pages take about six hours per cycle. Sparse traffic or a disabled scheduler may delay checks.

Use **立即核对本页** for a manual sample. Review alerts in **优化总览**. Compare title, description, canonical, Robots and X-Robots-Tag, including noindex, with the first fresh sample free of issues. Missing or duplicate tags, redirects, access failures and uncertain freshness deserve a **完整复检**. Unverified samples cannot replace the baseline. After an intended change, confirm **设为新基准** on an eligible sample less than an hour old.

**暂停监测** retains data and allows manual checks. Save and enable again to resume. Removing an ID clears its records. Confirm **关闭并清空** to remove the schedule and monitoring data. The site keeps the baseline and latest sample per page plus the latest 24 state changes. Deactivating the plugin unschedules checks. Reactivation checks the earlier authorization. Uninstalling stops monitoring and keeps data by default. Checks request only this site's public pages and produce dashboard alerts. They send no emails, call no AI and never change output ownership.

## Bulk editing, migration and recovery

Start with one field on one staging page. Preview, cancel and check that nothing changed. Repeat, confirm and recheck the public URL. Undo the batch and compare the same URL again before doing a larger edit.

**筛选匹配** counts current query matches across pages. Each page lists only items you can edit. The search excludes layout types before pagination and can include noindex pages. A latest-posts homepage is handled separately in settings. If a type becomes a layout after preview, its pending search edits are skipped. Past batches still use their original undo checks.

Open **SEO 优化 → 批量修改 → 搜索信息** or select eligible rows in the site audit and use **加入批量修改**. A default value can appear even if nobody entered a manual override. Choose **保持现值** for unrelated fields and **仅补未手填项** to fill blanks. **统一填写或替换** may replace existing values. Clearing a manual value restores the default. Select **预览所选修改**, compare the results and ownership, and use **确认应用这批修改** within 30 minutes. Use [batch verification](#seo-operations) for saved tags, or inspect up to three pages at a time in the full public report.

| Task | Workflow |
| --- | --- |
| Fill blank fields | Select 1–20 public items in **批量修改**. Use the fill-only mode and review the before/after values. |
| Migrate SEO metadata | See [switching SEO plugins](#switch-seo). Review eligible fields before applying a batch. The existing plugin and its metadata are left intact. |
| Edit in a spreadsheet | **导入与导出** exports same-site UTF-8 CSV. Keep `id` and `url` first and remove unused columns. A file supports 500 data rows and 4 MiB. Select batches of 20. In overwrite mode, blank values can clear fields. |
| Transfer redirects | Use the site's JSON format, up to 20 records per batch. Route import adds new rules. Keep a separate full backup. |
| Recover editor changes | An administrator can open **SEO 修改历史与恢复**, compare current and previous values, select fields, preview and confirm. |
| Undo a batch | Open **搜索信息 → 批次历史 → 查看批次 → 撤回这批修改**, select the batch and review its outcome. Later edits can prevent a field from being restored. |

### CSV example for two fields

Export your own file first and keep its real IDs and URLs. The following example shows the column order and how to quote a comma. It uses a placeholder site.

```csv
id,url,title,description
42,https://example.org/night-walk/,Night sky walk,"Route, meeting time and weather policy"
```

A file with 43 data rows needs three batch previews. Batch 3 contains the final three rows. Review each diff before confirming. Keep the untouched export for reference.

## GEO and published Q&A

Open **GEO 优化 → 网站检查**. Search by title or open a content ID. Select **检查内容** to inspect saved text, then **定位原文** to find the passage. Editors do not have to register questions or configure an AI model. Administrators can select up to three pages and compare the public responses. When a public sample expires after an hour, inspect it again before considering the item resolved.

For the course above, a useful question might be *What happens in cloudy weather?* Find the published policy, identify any exceptions and confirm the date range. Avoid inventing a cancellation rule.

1. If needed, open the optional answer editor in **更多操作**. Enter up to three questions, verified answers, relevant conditions and public references where available.
2. Choose **保存草稿并预览**. This saves a per-user draft. The public body remains unchanged.
3. On an eligible published, non-password-protected page, a user with edit and publish capabilities can confirm the facts and choose **确认写入公开正文**. **This edits the live page body.**
4. Inspect the anonymous response. Later updates replace only an intact plugin-managed region. If the source changed, review it and preview again.
5. Use **已写入的问答 → 撤回上次写入** to reverse an eligible insertion. If a human edited the region, compare WordPress revisions before deciding what to keep.

The checks report local evidence. They cannot tell you whether an AI system cited the page.

Check dates and exceptions on articles, units and test conditions on products, and regions and audiences on service pages. If no explicit attribution is found, open the original source before deciding whether to add one.

## Paginated archives

Open **系统设置 → 公开输出 → 类型目录、分类与标签分页**. Paste the actual second page of a public type or term archive. Enter the real number of pages (2–100). Use this only for one primary listing with unique page content. Leave the tab open for the serial check. The first page must declare itself as canonical. Later pages must have no existing canonical, no indexing block and a verified rendering receipt.

By default, only missing canonical URLs are considered. For repeated titles, optionally enable page numbers if the WordPress document title filter is available. Descriptions require a supported Linglingqi catalog hook. Uncheck unsupported fields and adjust them in their current component. Each term archive needs its own review. Page one and requests containing additional filters are left unchanged.

Within 15 minutes confirm the archive, page range and any narrowly scoped handoff. Other ownership settings remain unchanged. Page two is checked again. Review the first, second, last and filtered pages after clearing relevant caches. Use **恢复默认** on the specific rule to undo. Repeated identical public samples do not establish cache freshness. The mobile comparison is in **核对结果 → 正文、图片与设备对照**.

### Dynamic lists on individual pages

1. Run **公开网址检查** and sample a listing with **检查所选入口** or recheck individual URLs. The internal links table refreshes after sampling. If the report cannot be refreshed, follow the reload link. A route requires actual anchors and recent samples. Check JavaScript-only links manually.
2. For a single primary list on a public page, use **系统设置 → 公开输出 → 独立页面中的动态列表**. Supply the post ID, the query key (for example catalog_page), and the verified last page. The base URL needs a query-free permalink, indexable content, local canonical ownership and no custom canonical. Choose **预览第 2 页**, confirm the page count and unique main list, then **保存分页规则** within ten minutes. Optional title and description settings support numbering. Keep the last page current. Clear caches and recheck the first, second and last pages. The template must render the content and links. Remove the rule to revert. Native pagination and mixed filters stay unchanged.

## Old URLs and team access

- **公开网址检查** covers up to 2,000 content items and 1,000 terms per segment, plus the homepage and applicable type archives. Reports last up to one hour from the start. Capture the findings before moving on. The next segment replaces the personal report. Duplicate and link comparisons are segment-specific.
- **主题与更新** groups matching primary phrases and surfaces older content. Review accuracy before changing an evergreen article.
- **网址维护** acts only when the old path returns 404. Use 301 for permanent moves, 302 or 307 for temporary moves, and 410 only for intentionally removed content with no replacement.
- A site administrator can enable **团队只读摘要** for selected roles. The dashboard summary does not grant site-wide editing or scanning privileges.

### Example redirect

1. Review repeated errors under **SEO 优化 → 网址维护 → 404 记录**. Enable path logging if needed. Records that have not reappeared for over 30 days can be cleaned up.
2. Under **跳转规则 → 新增规则**, enter the exact old path, such as `/old-guide/`. Preserve its trailing slash. For a permanent move select 301 and provide a full same-site destination or its content ID. A 410 rule needs no destination.
3. Test the old path anonymously and confirm the final page. Pause, edit or remove an incorrect rule. Update links at their source. Recheck **公开网址检查** and run **内链与死链**. The link checker only counts confirmed HTTP 404 and 410 responses as dead links.

**Before removing the plugin**, check **系统设置 → 卸载策略**. By default deletion retains plugin data. Decide whether to remove the locally stored AI key first. Opting into cleanup removes the site's AI configuration and usage records, settings, fields, batches, reports, routes and eligible GEO data upon deletion. Published Q&A remains in post content. Review and withdraw managed insertions first if needed.

See [reports and troubleshooting](operations.md) for retention periods, stale data and recovery steps.
