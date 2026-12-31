# 007SEOGEO 版本日志 · Changelog

[中文版本索引](docs/history.zh-CN.md) · [使用指南](docs/guide.zh-CN.md) · [User guide](docs/guide.md) · [升级与回退 / Upgrade and rollback](docs/updates.md) · [Releases](https://github.com/bpvips/007SEOGEO/releases)

按站长能感知的行为变化记录。站内编辑和检查历史见[运行记录](docs/operations.zh-CN.md)。This file tracks product changes. For changes on an individual website, see [site records](docs/operations.md).

## [2.0.0](https://github.com/bpvips/007SEOGEO/releases/tag/v2.0.0) · 自动 SEO 与站内 GEO 核验

- 搜索预览标明来源。可直接使用标题、摘要、正文、分类说明和可核对的商品属性，手填字段仍优先。交由其他组件输出时可以保存备用模板。
- GEO 直接读取已有内容，定位问答、参数、比较依据、截止日和前后矛盾。已有问答草稿、发布与撤回入口保留。管理员可用匿名页面对照保存内容。
- 修正中文网址编码、静态首页重复采样、分类说明误报空白、长型号表格溢出、预览返回丢失选择，以及空折叠问题借用下一段的情况。长文章分段读取，保留局部检查提示。
- [安装包](https://github.com/bpvips/007SEOGEO/releases/download/v2.0.0/007SEOGEO-2.0.0.zip) · [使用图解](docs/start-2.0.zh-CN.md) · [升级与回退](docs/updates.md)。同版本的试用包需要手动覆盖安装。

**English.** Automatic field previews, source labels, direct GEO passage review, safer batch navigation, and fixes for encoded URLs and small screens. Existing overrides and ownership choices remain intact. AI and adding Q&A are optional.

## [1.22.0](https://github.com/bpvips/007SEOGEO/releases/tag/v1.22.0) · 2026-12-30

- **冲突保护**　识别启用中的 Yoast SEO、Rank Math、All in One SEO、SEOPress、The SEO Framework 和 Slim SEO。凌凌漆暂停重叠标签和地图调整，保留检查、迁移及密码页保护。不会自动停用或删除第三方插件。
- **旧站切换**　对 Yoast SEO、Rank Math、SEOPress 和 The SEO Framework 中符合条件的单页字段分批预览、确认、核对和撤回。其余来源通过本站 CSV 模板或单页手工核对。
- **保留旧值**　写入时重新检查来源、页面地址和分工。保留已有手填值、原插件数据和后续人工修改。停用旧插件后请重新检查公开响应及站点地图。

[安装包](https://github.com/bpvips/007SEOGEO/releases/download/v1.22.0/007SEOGEO-1.22.0.zip) · [SHA-256](https://github.com/bpvips/007SEOGEO/releases/download/v1.22.0/007SEOGEO-1.22.0.zip.sha256) · [切换教程](docs/guide.zh-CN.md#switch-seo) · [升级说明](docs/updates.md)

**English** · Pause overlapping output when another recognized suite is active. Review a supported source, confirm selected per-page metadata and verify public output after manually switching plugins. Existing source records remain untouched.

Requires WordPress: 6.8
Requires PHP: 7.4

## [1.21.1](https://github.com/bpvips/007SEOGEO/releases/tag/v1.21.1) · 2026-12-30

- **单次输出 Token**　单页和批量 SEO 共用文字设置，图片说明可独立选择。跟随模型时省略 max_tokens，自定义时按请求传入正整数。
- **升级与费用**　新配置默认跟随模型。旧配置保留原来的 2,000 和 256。每日次数、连接测试、分段大小和写入前确认不变。
- **发送前后**　先核对输出方式，变更后重新预览。模型达到长度限制时说明原因，不采用残缺结果，不自动重试。
- **合并本地 1.21.0**　优化总览的历史 H1 与标题分组、网站检查可见行以及已保存公开报告和内链分块的加载。保留原有检查语义。

[安装包](https://github.com/bpvips/007SEOGEO/releases/download/v1.21.1/007SEOGEO-1.21.1.zip) · [SHA-256](https://github.com/bpvips/007SEOGEO/releases/download/v1.21.1/007SEOGEO-1.21.1.zip.sha256) · [设置教程](docs/ai.zh-CN.md#output-tokens) · [升级说明](docs/updates.md)

**English** · Select provider defaults or custom per-request token limits independently for SEO text and image Alt suggestions. Existing configurations retain their previous limits. Includes the local 1.21.0 performance improvements.

Requires WordPress: 6.8
Requires PHP: 7.4

## [1.20.1](https://github.com/bpvips/007SEOGEO/releases/tag/v1.20.1) · 2026-12-29

- **批量 AI**　全选和取消后，实际选择、已选数量和预览按钮保持同步。取消变更会保留原选择与建议。
- **总览**　站内待办、公开检查结果和时效分开显示。H1 数量与检查列表使用相同的筛选规则，标明历史记录和采样时间。
- **内链**　抽查结束后重新读取当前报告，更新路径、过滤数量和列表。更新失败时可手动刷新。
- **复检与编辑**　分清外部负责、值相同、来源未确认和缓存时效。AI 发送材料与仅在本地显示的预览及公开样本分开。GEO 问答缺少资料链接时提醒核对。

[安装包](https://github.com/bpvips/007SEOGEO/releases/download/v1.20.1/007SEOGEO-1.20.1.zip) · [SHA-256](https://github.com/bpvips/007SEOGEO/releases/download/v1.20.1/007SEOGEO-1.20.1.zip.sha256) · [升级说明](docs/updates.md)

**English** · Fix batch AI selection, refresh internal link reports after sampling and clarify local and public evidence. Preserve existing output routing and API request contents.

Requires WordPress: 6.8
Requires PHP: 7.4

## [1.20.0](https://github.com/bpvips/007SEOGEO/releases/tag/v1.20.0) · 2026-12-29

- **批量优化**　一次选择 1–20 页，核对发送材料与用量后逐页分析。支持编辑并选择标题和描述，拦截批内重复文案，写入前再次检查来源和输出负责方。
- **公开验收**　批量修改和撤回后，可逐页核对公开标签，暂停、继续或只重试未通过的页面。缺少可靠证据时显示未验证。
- **重点页监测**　选择最多 12 页，WP-Cron 每小时轮查其中一页。可核对标签和访问变化、更新基准或暂停。
- **图片说明**　检查正文中的本地图片资源，区分装饰与具名控件。可选择支持图像输入的模型逐张起草 Alt，预览后才写入。

[安装包](https://github.com/bpvips/007SEOGEO/releases/download/v1.20.0/007SEOGEO-1.20.0.zip) · [SHA-256](https://github.com/bpvips/007SEOGEO/releases/download/v1.20.0/007SEOGEO-1.20.0.zip.sha256) · [图文教程](docs/ai.zh-CN.md#batch-ai) · [升级与回退](docs/updates.md)

**English** · Draft page metadata in batches, check public output after applying or reverting changes, monitor a rotating list of pages, and review image resources with optional visual Alt suggestions. The new AI features and monitoring require separate opt-in.

Requires WordPress: 6.8
Requires PHP: 7.4

## [1.19.0](https://github.com/bpvips/007SEOGEO/releases/tag/v1.19.0) · 2026-12-29

- **功能选择**　AI 助手按搜索展示、内容优化、页面关联分组。常用组合一次选中标题、描述和内容诊断，保留已选项目。总开关已开但未选功能时，给出设置入口。
- **接入和额度**　区分已保存的配置与本次连接测试，按已保存的上限展示今日用量。调整设置前可放弃未保存的修改。
- **页面分析**　核对任务、已保存页面的摘录、服务与额度。标题或描述由其他组件负责时，发送前提示分工。检查详情保留只读操作。
- **采用与还原**　填入表单后显示待保存状态，支持键盘原位还原。保存后可在面板顶部查看个人记录和复检入口。

[插件安装包](https://github.com/bpvips/007SEOGEO/releases/download/v1.19.0/007SEOGEO-1.19.0.zip) · [SHA-256](https://github.com/bpvips/007SEOGEO/releases/download/v1.19.0/007SEOGEO-1.19.0.zip.sha256) · [AI 图文教程](docs/ai.zh-CN.md) · [升级与回退](docs/updates.md)

**English** · The AI workflow now groups tasks, explains empty selections, displays daily usage and separates filling a field from saving it. The release preserves existing settings and requires explicit confirmation to send data.

Requires WordPress: 6.8
Requires PHP: 7.4

## [1.18.0](https://github.com/bpvips/007SEOGEO/releases/tag/v1.18.0) · 2026-12-29

- **公开标签**　单独筛选内容与归档的同名标题或描述。新样本排除不索引和规范网址指向其他页面的情况。未确定时效、身份或跳转关系的结果只作线索。
- **页面标题**　对齐编辑器、已存正文和 HTML 的层级判断，区分侧栏目录与正文，聚合同类归档卡片的模板提示。
- **结构化资料**　对照同一文档内的作者、发布者、机构标志、品牌及型号引用。按权限和实际负责方显示处理入口。
- **商品介绍**　在同类型和同一公开分类中对比常见属性，提示只复述品名的描述。缺少信息时保留人工判断，不自动填值。
- **内链与死链**　定位仍指向空分类的来源。零直接关联、页面明确提示暂无内容、地图已排除和真正的失效地址分别记录。

[安装包](https://github.com/bpvips/007SEOGEO/releases/download/v1.18.0/007SEOGEO-1.18.0.zip) · [SHA-256](https://github.com/bpvips/007SEOGEO/releases/download/v1.18.0/007SEOGEO-1.18.0.zip.sha256) · [使用说明](docs/guide.zh-CN.md) · [回退](docs/updates.md)

**English** · Compare public metadata across page types, inspect shared heading patterns, verify local structured-data references, review common product properties and trace links to empty categories. No automatic content changes.

Requires WordPress: 6.8
Requires PHP: 7.4

## [1.17.0](https://github.com/bpvips/007SEOGEO/releases/tag/v1.17.0) · 2026-12-29

- **动态分页**　复制第 2 页实际地址，输入总页数。核对每页的规范地址、标题和描述。在兼容目录中可单独为重复标题或描述加页码。需预览确认，可恢复默认，不改全站分工。
- **分享标签**　按 Open Graph 和 X Card 分别说明已有输出、资料缺项和授权状态。可带入最近复检编号。确认前复查访客页面，冲突时跳过，开启后验证失败时尝试恢复原授权。
- **检查范围**　新批量修改与网站检查共同排除布局类型，区分匹配总数与当页可编辑数。保留旧批次撤回流程。
- **复检时效**　匿名请求支持一次性页头回执。命中缓存、凭据不符或证据不足仍提示未验证。恢复全站分工前，再用普通访客请求检查冲突。

[安装包](https://github.com/bpvips/007SEOGEO/releases/download/v1.17.0/007SEOGEO-1.17.0.zip) · [校验文件](https://github.com/bpvips/007SEOGEO/releases/download/v1.17.0/007SEOGEO-1.17.0.zip.sha256) · [分页教程](docs/guide.zh-CN.md#目录和分页) · [升级与回退](docs/updates.md)

**English** · Review paginated titles, descriptions and canonical URLs per archive. Diagnose missing social tags and recheck before authorizing. Exclude layouts from new SEO batches. Verify per-request head rendering while keeping uncertain cache observations separate.

Requires WordPress: 6.8
Requires PHP: 7.4

## [1.16.0](https://github.com/bpvips/007SEOGEO/releases/tag/v1.16.0) · 2026-12-28

**比较相关页面，跟进保存结果。** 在「系统设置 → AI 接入」按需启用「智能内链」或「主题重叠」。两项默认关闭，升级保留原连接、已选项目和每日分析上限。

- **智能内链与主题重叠**　先在本站查看最多 6 个候选，逐页勾选并确认后再发送。服务商收到所选候选的临时序号、名称、目标词、摘要和已有链接状态，候选网址和真实页面编号留在本站。可定位锚文本、复制网址或核对两页如何分工。不会自动插入内链、合并或删除页面。主题接近不能证明两页在争夺排名。
- **事实保护**　将搜索标题、描述里的关键说法与本页名称和摘录核对，改写则与原句核对。发现部分数值、型号、否定、适用范围或承诺缺少支持时，拒绝本组建议。仍需人工核实条件、例外和出处。
- **我的优化记录**　按页面和管理员加密缓存最近最多 8 次成功分析，最长 30 天。标题、描述、目标词和读者意图经「采用」并实际保存为相应新值后才记录。标题、描述可继续与保存后取得、距今不超过 1 小时的公开复检样本对照。
- **四项修复**　修正后台请求方法判断，恢复编辑器「查找可链接页面」、结构化数据模板预览与保存、站点验证标签复检与保存，以及团队只读摘要权限保存。格式错误的角色列表会被拒绝，仍可经确认清空全部勾选。

**升级后可先检查**　无需启用 AI 即可在普通文章中查找内链、预览模板。需要跨页分析时，先确认候选资料可以外发，调用可能计费。采用新标题并保存后，重新复检原网址，检查实际标题的内容与数量。

[插件 ZIP](https://github.com/bpvips/007SEOGEO/releases/download/v1.16.0/007SEOGEO-1.16.0.zip) · [SHA-256 摘要](https://github.com/bpvips/007SEOGEO/releases/download/v1.16.0/007SEOGEO-1.16.0.zip.sha256) · [AI 操作说明](docs/ai.zh-CN.md) · [升级与回退](docs/updates.md)

**English** · Two opt-in tasks suggest internal links and compare search intent across individually selected pages. Review up to six candidates before confirming. Their actual IDs and URLs stay local. New checks flag unsupported claims in titles, descriptions and sentence rewrites. Private, encrypted history keeps up to eight successful analyses per page and administrator for up to 30 days. A field must change and be saved to count as adopted. Recheck the public title and description separately. This release also fixes submissions for editor link lookup, Schema templates, site verification tags and team access. [User guide](docs/guide.md)

Requires WordPress: 6.8
Requires PHP: 7.4

## [1.15.0](https://github.com/bpvips/007SEOGEO/releases/tag/v1.15.0) · 2026-12-28

**从检查结果找到要改的那句话**　「系统设置 → AI 接入」新增「问题解读」和「正文改写」。两项各有开关，升级后均关闭。1.14.0 已保存的连接、原五项选择和全站每日上限继续有效。新安装的站点默认关闭 AI 和全部七项功能。

- **问题解读**　从已保存页面的本站检查结果中选取最多五项。勾选后，除本次预览的页面字段和摘录，还会发送这些检查项的代号与短标签。结果按原检查项展示含义与下一步操作。没有符合条件的问题时不提供解读。
- **正文分段**　长文可切换摘录，每次只发送选中的一段，正文最多 3,200 字符。切换段落只读取本站内容。确认分析其他段落时，若没有可复用的缓存，会另计分析次数。
- **定位与对照**　内容诊断和正文改写提供「定位原句」。无法在编辑器唯一定位时，回到本次摘录核对。改写建议展示原句、改写和理由。点击「复制建议」仅复制文本，需自行核对事实、单位和限制条件，再到原编辑器修改并保存。

**验证示例**　从一篇有标题跳级的已保存文章开始。只勾选「问题解读」，核对预览里列出的本站检查项。再选一段长文试用「正文改写」，复制一条建议后检查原文仍保持原样。服务商可能计费。

[插件 ZIP](https://github.com/bpvips/007SEOGEO/releases/download/v1.15.0/007SEOGEO-1.15.0.zip) · [SHA-256 摘要](https://github.com/bpvips/007SEOGEO/releases/download/v1.15.0/007SEOGEO-1.15.0.zip.sha256) · [AI 使用指南](docs/ai.zh-CN.md) · [升级与回退](docs/updates.md)

**English** · Two new opt-in tasks explain existing checks and suggest sentence revisions. Upgrades preserve existing choices. Both additions start off. Enabling explanations for a request includes up to five local finding codes and labels alongside the reviewed page fields and excerpt. Choose one segment of a long article at a time. Locate a quoted sentence in the editor or review it in the excerpt. Copying a suggestion leaves the original text untouched. Check facts, conditions and units before editing and saving. [User guide](docs/guide.md)

Requires WordPress: 6.8
Requires PHP: 7.4

## [1.14.0](https://github.com/bpvips/007SEOGEO/releases/tag/v1.14.0) · 2026-12-28

**可选的单页 AI 分析**　已有站点可以直接从 1.12.2 升级。原有站内检查、公开复检和 GEO 问答整理仍然无需 AI 账号。

- **按需启用**　在「系统设置 → AI 接入」选择凌凌漆官方或自定义 OpenAI 兼容接口。标题建议、描述建议、关键词推荐、搜索意图和内容诊断各有独立开关，默认全部关闭。只需改标题时，可只开标题建议。
- **先核对再发送**　具备站点管理权限且能编辑当前页面的用户，可在原生编辑器、兼容构造器或网站检查单页详情中打开分析。确认前核对目标接口、模型、已保存字段与正文摘录。即使只选一个任务，也请检查全部待发送资料。外部服务可能计费。
- **逐项采用**　编辑器可填入候选标题、描述、目标词或读者意图。核对后再保存。网站检查详情仅供查看。内容诊断必须能在本次摘录中定位引文，不自动改写正文。
- **用量控制**　全站每日分析上限默认 20 次，可设为 1–500 次。符合条件的相同结果可加密复用 30 分钟。命中缓存不占新次数，重新分析会跳过缓存。已知 token 用量与未返回用量的次数分别显示。

**安装与升级**　[插件 ZIP](https://github.com/bpvips/007SEOGEO/releases/download/v1.14.0/007SEOGEO-1.14.0.zip) · [SHA-256 摘要](https://github.com/bpvips/007SEOGEO/releases/download/v1.14.0/007SEOGEO-1.14.0.zip.sha256) · [AI 接入、发送范围与操作](docs/ai.zh-CN.md) · [升级与回退](docs/updates.md)

**English** · Version 1.14.0 introduces optional AI assistance for one page at a time. Enable individual tasks in settings. All five start off. Administrators with permission to edit the page can review the destination, model, saved fields and excerpt before sending them to the selected provider. A request may incur charges. The editor lets you adopt individual suggestions before saving. The audit detail view remains read-only. Diagnostics must quote the reviewed excerpt. The default daily limit is 20 analyses per site, with encrypted reuse of matching results for up to 30 minutes. [User guide](docs/guide.md) · [Updates and rollback](docs/updates.md)

Requires WordPress: 6.8
Requires PHP: 7.4

### 1.13.0 · 仅本地交付 / Local build only

加入可选的服务地址、密钥加密保存、模型列表、手填模型 ID 和固定消息连接测试。**此版本没有单独的 GitHub 发行包或标签。** 上述能力随 1.14.0 首次在 GitHub 发布。使用 1.13.0 本地包的站点，升级后请核对原接口与模型，按需开启单页功能。

This local build introduced provider setup, encrypted credential storage, model selection and a fixed-message connection test. GitHub users receive these features in 1.14.0 without an intermediate install.

## [1.12.2](https://github.com/bpvips/007SEOGEO/releases/tag/v1.12.2) · 2026-12-28

**后台界面与报告阅读**　从总览直接进入待办页面，先看具体问题，需要时再展开原始证据。原有 SEO 和 GEO 规则、站点资料与输出分工保持不变。

- **总览与检查**　优先核对列表按行显示页面和原因。公开复检保留 SEO、GEO 两列。长说明可以展开，例如从「1 张图片缺少 Alt」查看原图文件名和具体检查结果。列表里的本站链接以路径显示，目标网址保持完整。
- **公开复检与设置**　勾选附加检查后，可在提交前看到额外请求次数。站点地图将配置状态和实际检测结果分开。尚未配置的站点验证标签默认收起。
- **编辑与维护**　搜索预览按需显示「查看全文」，清空首页字段时提示默认值行为。批量修改显示已选数量和批次历史入口。GEO 页面保留核验记录、复检与问答操作。
- **品牌与动效**　管理菜单、插件列表、编辑面板和兼容构造器采用本地品牌图标。站点前台图标不变。总览地球移出视口时暂停，右上角「界面动效」可关闭动画。偏好保存在浏览器，系统的减少动态效果设置优先。

**升级**　请先备份数据库及插件文件。GitHub 版可下载 [007SEOGEO-1.12.2.zip](https://github.com/bpvips/007SEOGEO/releases/download/v1.12.2/007SEOGEO-1.12.2.zip) 和 [SHA-256 摘要](https://github.com/bpvips/007SEOGEO/releases/download/v1.12.2/007SEOGEO-1.12.2.zip.sha256)。若已安装同版本号的早期预览包，后台不会提示同号更新。需要切换时，请上传正式 ZIP 并选择替换现有版本。其他版本见[升级指引](docs/updates.md)。

**English** · The dashboard now pairs each priority page with its first issue. Expand the evidence for details. Review extra request counts before sampling, distinguish sitemap settings from observed results, and expand long search previews only when needed. Admin screens use bundled brand assets. The motion switch saves a browser preference and respects reduced motion. The site icon, existing field ownership and SEO/GEO rules stay unchanged.

Back up the database and plugin files first. If you installed an earlier preview numbered 1.12.2, upload the release ZIP and choose to replace the existing plugin. WordPress will not offer a same-version update. See [upgrade and rollback](docs/updates.md) for other versions.

Requires WordPress: 6.8
Requires PHP: 7.4

## [1.12.1](https://github.com/bpvips/007SEOGEO/releases/tag/v1.12.1) · 2026-12-27

本次修复 1.12.0 的公开检查和低内存扫描问题，新增按归档单独核对分页规范网址的流程。

- 内容类型目录与分类归档可以沿真实翻页链接逐页核对。管理员确认后只补指定页段缺失的 Canonical，可移除规则。升级不会自动更改全站输出分工。
- 正常日期保留在检测记录中，不计为待优化项。未启用本站图片地图时不把没有采样的图片算成缺失。
- 同址两次取样会标出主要标签一致或变化。无法确认缓存时效时，继续保留未验证状态。
- 共用 H1 和标题跳级按归档模板归类。已链接的空分类与 404、410 分开显示。快速配置会解释谁负责输出。
- 全站扫描按可用内存缩小批次。遇到超大内容时保留进度并提示如何恢复。

升级前备份数据库和插件。使用 007SEOGEO-1.12.1.zip 或在 WordPress 已安装插件列表检查更新。升级后请重新取样。如需修正归档分页，进入「系统设置 → 公开输出 → 类型目录、分类与标签分页」，粘贴实际第 2 页网址，先检查再确认。

**English.** Review a single archive's verified page range before enabling self-referencing canonicals. Shared headings, zero-count terms, disabled image maps, routine dates and repeated samples now have separate explanations. Site checks adapt to memory pressure and pause with progress intact.

[验证与限制 / Validation and limits](docs/development.md#checks-121)

## [1.12.0](https://github.com/bpvips/007SEOGEO/releases/tag/v1.12.0) · 2026-12-27

本版合并了抓取与索引诊断、结构化数据验证、内容质量和图片地图性能改进。

- 总览和公开复检识别中文路径、组合索引指令和特定爬虫限制。可分别核对 Googlebot、Baiduspider、Bingbot 和 Yahoo Slurp。
- 对照 HTTP Link、HTML Canonical、跳转及相对地址。内链分析补充 WordPress 查询循环及 product-page 分页。
- 核对嵌套 JSON-LD、同页 @id 引用、面包屑、作者、商品变体、价格和有效期，区分询盘与销售页面。
- 新增疑似内容死链、空正文、标题模板和交互翻页提示。公开复检可选手机与桌面响应对照，每页最多增加一次匿名本站请求。
- 检查 XML lastmod 与页面时间。识别部分构造器正文和公开商品资料变更，保留地图提供者给出的时间。
- 图片地图按批建立候选清单，限制同时运行的任务。首次生成大站地图需要时间，暂未完成的子图可能返回 503 和 Retry-After。

原 GitHub 版用户请备份数据库和插件文件，在 WordPress 插件列表中检查更新，或安装附件 007SEOGEO-1.12.0.zip。升级后重新采样，已有历史报告不会补入新证据。

**English.** Check per-crawler directives, canonical headers, pagination and nested structured data. Compare desktop and mobile HTML, inspect content quality and dates, and rebuild image maps in bounded steps.

[验证与限制 / Validation and limits](docs/development.md#checks-112)

## [1.11.0](https://github.com/bpvips/007SEOGEO/releases/tag/v1.11.0) · 2026-12-27

本版重点修复动态目录里“能点进去，却被提示没有访问路径”的问题。

- **内链路径**会在近一小时的可用样本中沿实际链接追踪第 2、3 页。分页样本不完整时，暂停孤立页判定。
- **目录分页**会核对标题、描述、规范网址、og:url 和网页结构化数据。默认仅检查。确认唯一主列表、分页参数和真实总页数后，才会调整本站负责的字段。
- **图片地图**对照公开页面和 XML。单独显示已排除、未确认和完整子地图中未列出的页面。
- **失效链接**保留 404、410 响应，区分地图排除和仍有引用的链接。
- **分享标签**每批可选 1–30 页，逐页预览和复检，支持暂停、继续与撤回。已有第三方输出会跳过。
- **图片说明**区分缺少 Alt、明确留空及带操作名称的图库缩略图。保留带链接的正文图片。

升级前备份数据库和插件文件。选择 007SEOGEO-1.11.0.zip，升级后重新运行公开网址检查及站点地图检测。目录分页和分享批次均需管理员确认。

**English.** Internal paths can include observed pagination links. Optional rules align metadata on confirmed dynamic listings. Compare sampled pages with image sitemaps, distinguish excluded URLs from broken links, review up to 30 pages of sharing tags in sequence, and distinguish empty control thumbnails from missing alt attributes.

[本版验证与限制 / Validation and limits](docs/development.md#checks-111)

## [1.10.0](https://github.com/bpvips/007SEOGEO/releases/tag/v1.10.0) · 2026-12-26

作者「凌凌漆」在 WordPress 插件列表中链接至 https://bpvips.com/ 。保留现有插件目录和数据。

- 校验后台参数、嵌套表单及导入文件，改进数据库标识符和查询参数绑定。保留批量预览、撤回及并发变更检查。
- 同一源码支持 GitHub 和 WordPress.org 两种构建。本次 GitHub 发行附件供原有用户在线更新，目录送检包不含 GitHub 更新器。
- 升级前备份数据库和插件文件。1.9.9.2 用户可在「已安装插件」点击「检查更新」。请勿同时启用两份插件。

The author link now points to https://bpvips.com/. This release validates admin inputs and uploads, improves prepared queries and preserves the existing plugin directory and data.

The attached GitHub build keeps online updates. A separate WordPress.org build omits the updater. Do not install both. Back up your files and database before upgrading.

[Plugin Check 结果与例外 / Checks and exceptions](https://github.com/bpvips/007SEOGEO/blob/v1.10.0/docs/plugin-check-1.10.0.md)

Requires WordPress: 6.8
Requires PHP: 7.4

## [1.9.9.2](https://github.com/bpvips/007SEOGEO/releases/tag/v1.9.9.2) · 2026-12-26

升级前备份插件和数据库。升级后请到「SEO 优化 → 网站检查」重新检查一次。旧报告会标为待重查，升级不会自动扫描全站。检查不会修改文章正文。

- 按剩余内存和内容大小限制单批读取量，缩短写锁占用时间。大报告按段查看，站内重复判断仍使用全站索引。
- 普通后台冷缓存不再同步等待 GitHub。保留 WordPress 定时更新和手动检查。首页可见性在展开详情时检查，地图页数在主动检测时计算。
- 站内扫描先完成，公开抽查由浏览器逐页发起，最多三页。遇到读取失败或页面隐藏时停止后续抽查。
- 识别正文首个标题为 H3–H6、向下跳级和 H1 后置，提供数量、筛选和位置。公开复检核对模板与构造器渲染的正文。正常返回上级章节不提示。

Back up the site and run a new site audit after updating. Existing reports are marked for review. The plugin does not rescan automatically on activation or edit article content.

- Bound scan batches by available memory and stored document size. Large reports use segmented views.
- Defer GitHub checks to native cron or an explicit check. Load homepage visibility and sitemap details on demand. Public samples run sequentially after the local scan.
- Review saved and rendered heading order, including deep initial headings, skipped levels and a late H1. Returning to an earlier section remains valid.

Requires WordPress: 6.8
Requires PHP: 7.4

## [1.9.9.1](https://github.com/bpvips/007SEOGEO/releases/tag/v1.9.9.1) · 2026-12-26

- 公开检查区分页面读取结果与缓存时效。已收到 HTML 但缺少回源证据时仍可核对标签，暂不自动消除已有问题。
- 核心站点地图支持按本站失效网址或根路径排除。能匹配现有内容时仍优先按编号跟踪。移除对应规则即可恢复，不影响页面收录设置。
- 公开页面只有一条非空短描述时，即使由其他组件负责，也会给出编辑建议。保留现有输出分工。

升级前请备份插件和数据库。1.9.9 用户可在「插件 → 已安装插件」检查更新。升级后重新检查网站及站点地图。

- Distinguish a successful page read from evidence of cache freshness. An uncertain sample cannot close an outstanding finding.
- Exclude unresolved same-site paths from WordPress core post and taxonomy sitemaps without changing indexing directives.
- Flag short descriptions observed in public HTML, including those managed by another component. Existing ownership settings remain unchanged.

Requires WordPress: 6.8
Requires PHP: 7.4

## [1.9.9](https://github.com/bpvips/007SEOGEO/releases/tag/v1.9.9) · 2026-12-25

升级前请备份数据库及插件文件。1.9.8.1 用户可在「插件 → 已安装插件」检查更新。升级后清理页面缓存，重新运行网站检查。已手动交给其他组件的描述仍由原组件负责，请复检后再决定是否调整。

- 修复凌凌漆主题和构造器产品页重复输出描述的问题。仅在本站负责且有可输出的描述时抑制已知的重复输出。未知来源仍需核实。
- 将基础设置、公开输出和内容建议分开显示。管理员完成全站检查后抽查最多 3 个本站页面，包含页头、可见 H1 和图片 Alt 检查。检查不会自动更改输出分工。
- 公开问题详情过期后保留待复检标记，直到同一标准地址的有效复检确认已解决。搜索描述较短时给出编辑建议。
- 识别公开 HTML 中的目录、列表和相关推荐链接。增加商品公开属性变量。
- 核心地图支持独立排除类型、分类法和单个内容。检测地图时抽查实际网址，提示 404、跳转或禁止索引信号。

Back up the database and plugin files. After updating, clear page caches and run the site audit again. Existing manual output assignments are preserved.

- Coordinate description output with compatible LingLingQi themes and builder catalog pages. Keep fallback descriptions when the plugin has no value.
- Separate saved checks, public evidence and editorial advice. A completed admin audit samples up to three local pages. Unresolved findings stay pending when detailed evidence expires.
- Recognize rendered lists and recommendations, support public product attributes in templates, and flag short descriptions as suggestions.
- Exclude selected objects or subtypes from WordPress core sitemaps independently of noindex. Sample rendered URLs for HTTP, redirects and indexing restrictions.

Requires WordPress: 6.8
Requires PHP: 7.4

## [1.9.8.1](https://github.com/bpvips/007SEOGEO/releases/tag/v1.9.8.1) · 2026-12-25

修正 WordPress「立即更新」和批量升级路径对安装包的校验。两个入口均要求匹配官方发行附件的 SHA-256 和插件目录、版本及兼容要求。插件不会擅自开启自动安装。

- 1.9.7 及更早版本请备份后上传本版 ZIP，选择替换现有插件并保持启用。
- 1.9.8 用户可从已安装插件检查更新。旧版在 AJAX 路径上未执行插件自身校验，建议手动核对本版摘要后上传一次。
- 此后可在「插件 → 已安装插件」点击「检查更新」，出现新版后点「立即更新」。

Fixes verification of the GitHub asset for WordPress AJAX and bulk plugin updates. For 1.9.7 or earlier, upload this ZIP once. For 1.9.8, we recommend verifying the digest manually before replacing the plugin because the old AJAX path skipped the plugin's digest check. Keep backups and leave the plugin active.

Requires WordPress: 6.8
Requires PHP: 7.4

## [1.9.8](https://github.com/bpvips/007SEOGEO/releases/tag/v1.9.8) · 2026-12-25

### WordPress 后台在线更新

- 1.9.7 及更早版本请先手动上传一次新版安装包，选择替换现有插件并保持启用。从 1.9.8 起，在「插件 → 已安装插件」点击「检查更新」，发现新正式版后可点「立即更新」。多站点请到网络管理后台操作。升级前备份数据库和插件文件。
- 更新只读取 bpvips/007SEOGEO 的最新正式版。新版本由 WordPress 提示，自动安装沿用站点现有策略。
- GitHub 安装包须通过文件大小、SHA-256、插件目录、版本和兼容要求检查。连接失败时仍可手动上传。

### WordPress plugin updates

For 1.9.7 and earlier, upload the new plugin ZIP once and replace the existing installation. Keep it active. From 1.9.8, use **Plugins → Installed Plugins → 检查更新** (Check for updates), then **Update now** when a newer stable version is available. Use Network Admin on multisite. Back up your database and files first.

Updates use the stable GitHub release asset, verify its SHA-256 digest and check the extracted plugin before replacement. WordPress retains control of automatic updates.

Requires WordPress: 6.8
Requires PHP: 7.4

## [1.9.7](https://github.com/bpvips/007SEOGEO/releases/tag/v1.9.7) · 2026-12-25

首个以 **007SEOGEO** 名义公开的 GitHub 发行版。WordPress 插件目录和 Text Domain 保留 `local-search-seo`。
First GitHub release under **007SEOGEO**. The WordPress plugin directory and text domain remain `local-search-seo`.

| 领域 | 中文 | English |
| --- | --- | --- |
| 搜索预览 | 在编辑器、首页及分类界面切换 Google / 百度与桌面 / 手机示意，查看截断提示和完整内容 | Preview Google and Baidu snippets on desktop or mobile, inspect possible truncation and expand the full text |
| 修改历史 | 比较基础 SEO 字段的修改人、修改前后值与当前值，选择字段生成恢复预览 | Compare previous and current editor values, see who changed them and preview a selective restore |
| 内容与内链 | 从已保存正文查找可链接的页面、原句和候选锚文本 | Review relevant destinations, source sentences and candidate anchor text in saved content |
| 结构化数据 | 按内容类型及直接所属分类设置图谱模板，支持排除编号和范围预览 | Preview conditional Schema rules by content type and assigned term with per-ID exclusions |
| 公开检查 | 按段检查大站，汇总可选资料、分享缺项和抓取线索 | Review large inventories in segments and group optional data, sharing and crawl findings |
| 站点与团队 | 支持公开验证标签核对和按角色查看只读进度 | Check homepage verification tags and grant selected roles access to a read-only progress summary |
| 批量维护 | 支持 UTF-8 CSV 分批预览和确认。增加分类、删除和父页改址提醒 | Preview and apply UTF-8 CSV changes in batches. Review old paths after term changes, deletions or parent moves |
| 修复 | 在脚本延迟时，GEO 与批量撤回仍须单独确认。修正 PHP 7.4 中文 CSV 和文件末尾处理 | Keep a separate confirmation step for Q&A and bulk undo when scripts load slowly. Handle UTF-8 CSV and end-of-file behavior on PHP 7.4 |

**升级注意**　重新打开编辑器并生成新预览。检查既有输出分工与公开响应。每段报告仅覆盖当前范围，进入下一段会替换前一份个人报告。
**After upgrading** reopen the editor, regenerate previews and review field ownership against public HTML. Moving to the next segment replaces the previous personal report.

**发布状态**　自托管、手动更新。仍有 WordPress.org 目录检查项。
**Distribution** is self-hosted with manual updates. See [verification scope and limitations](docs/development.md).

## 早期里程碑 · Earlier milestones

以下摘要依据早期安装包的插件头和随包说明整理。详见 [0.1.0 至 1.9.6.1 逐版记录](docs/history.zh-CN.md#archive)。本仓库的 GitHub 发行记录从 1.9.7 开始。These summaries describe earlier development. They do not imply corresponding GitHub downloads or tags.

| 版本 | 中文 | English |
| --- | --- | --- |
| 1.9.6.1 | 完善让权提示、多页分享核对及大站趋势性能 | Improved ownership feedback, grouped sharing checks and large-site reporting |
| 1.9.6 | 本地目标词候选、商品字段试读、渲染回执与个人任务趋势 | Added local focus phrase candidates, field sampling, render receipts and personal trends |
| 1.9.5 | 高级索引策略、商品系列、302/307/410 和本站 JSON 备份恢复 | Added index controls, product groups, more URL responses and same-site JSON transfer |
| 1.9.4 | 增加相关词、读者意图和内容更新核对 | Added related phrases, reader intent and content age review |
| 1.9.3 | Open Graph 与 X Card 分开管理，图片地图可选 | Added independent sharing controls and optional image sitemaps |
| 1.9.0–1.9.2 | 扩充结构化资料、图片核对、改址提醒及缓存状态 | Expanded structured data, image checks, URL change reminders and cache diagnostics |
| 1.8.0 | 原生和兼容构造器的发布前检查 | Added pre-publication checks for native and supported builder editors |
| 1.7.0 | 检查站内链接、入口路径、跳转及失效响应 | Added internal link, navigation path, redirect and broken-link checks |
| 1.6.0 | 引入多页面匿名采样和跨页重名对照 | Added public sampling and cross-page duplicate comparisons |
| 1.5.x | 增加模板、旧插件迁移、链接修改预览及证据修复 | Added templates, migration and link previews, then refined evidence handling |
| 1.4.0 | 原生编辑器检查草稿与正文结构 | Added draft and content structure checks in the native editor |
| 1.0–1.3 | 四模块导航、通用内容类型、品牌资料、快速配置及分开的 SEO / GEO 状态 | Established the four modules, content types, brand facts, quick setup and separate SEO and GEO indicators |
| 0.5–0.6 | 公开 HTML 复检、字段分工、结构化资料、可预览及撤回的问答 | Introduced public HTML comparisons, field ownership, structured data and reversible Q&A |
| 0.1–0.4 | 本地搜索字段、分批检查、缺项筛选、批量撤回和 301/404 管理 | Introduced local metadata, resumable checks, missing-field filters, batch undo and URL maintenance |
