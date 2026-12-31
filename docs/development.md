# 开发与集成 · Developer guide

[Home](../README.md) · [中文首页](../README.zh-CN.md) · [Contributing](../CONTRIBUTING.md) · [Changelog](../CHANGELOG.md)

本页对应 2.0.0。公开仓库包含可运行插件、离线探针、打包脚本和 CI 配置。集成测试请使用独立的临时 WordPress 站点，不能拿生产站做写入或卸载实验。

The public repository contains the runtime, offline probes, packaging script and CI configuration. The examples below target 2.0.0. Hooks are implementation references for this version. Review the relevant source when upgrading.

## Build locally · 本地验证

Use PHP with DOM, mbstring and cURL, Python 3 and Node.js. Run from the repository root.

```sh
python tests/verify.py
php tests/seo197-boundary.php
python tests/build-release.py 007SEOGEO-2.0.0.zip
python tests/build-release.py --channel wordpress-org local-search-seo.2.0.0.zip
```

- [verify.py](../tests/verify.py) checks release headers, required files, upstream attribution, PHP and JavaScript syntax, and inspection and sitemap probes.
- [seo197-boundary.php](../tests/seo197-boundary.php) exercises the CSV reader without WordPress, including UTF-8, quoting, final line endings and row limits.
- [build-release.py](../tests/build-release.py) packages only the allowed runtime files under `local-search-seo/`. It refuses to overwrite an existing archive and compares the extracted entries with the source.
- [Plugin checks](../.github/workflows/plugin-checks.yml) runs in GitHub Actions. It does not deploy to WordPress or submit a plugin to WordPress.org.

构建脚本需要新的输出路径。发布附件只能包含插件目录。版本号在入口文件头、版本常量和插件说明的 Stable tag 中保持一致。若只改仓库文档，请保留已发布的标签和安装包。

## Where to make a change · 代码地图

| Area | Sources | Review focus |
| --- | --- | --- |
| Bootstrap and lifecycle | [Entry](../local-search-seo/local-search-seo.php) · [Lifecycle](../local-search-seo/includes/lifecycle.php) · [Uninstall](../local-search-seo/uninstall.php) | Activation, cleanup choices and per-site boundaries |
| Ownership and rendering | [Routing](../local-search-seo/includes/output.php) · [Frontend](../local-search-seo/includes/frontend.php) · [Metadata](../local-search-seo/includes/metadata.php) | Saved value, effective owner and generated output |
| Public observations | [Inspection](../local-search-seo/includes/inspection.php) · [HTTP transport](../local-search-seo/includes/sitemap-inspection.php) · [Status](../local-search-seo/includes/sample-state.php) | Anonymous same-site requests, redirects, response size and freshness |
| Checks and inventories | [Audit](../local-search-seo/includes/audit.php) · [Coverage](../local-search-seo/includes/coverage.php) · [Links](../local-search-seo/includes/site-links.php) | Scope, pagination, cache expiry and partial results |
| Editor and previews | [Editor checks](../local-search-seo/includes/editor-check.php) · [Search preview](../local-search-seo/includes/search-preview.php) · [Builder](../local-search-seo/includes/builder-editor.php) | Unsaved input, focus, accessibility and fallback values |
| Structured data | [Schema](../local-search-seo/includes/schema.php) · [Rules](../local-search-seo/includes/schema-rules.php) · [Products](../local-search-seo/includes/modules/product-sources.php) | Evidence, stable IDs and duplicate prevention |
| GEO and Q&A | [Entities](../local-search-seo/includes/core/entities.php) · [Checks](../local-search-seo/includes/geo-detection.php) · [Publishing](../local-search-seo/includes/geo-compose.php) | Draft ownership, publication rights and manual edits |
| Writes and recovery | [Confirmation](../local-search-seo/includes/confirm.php) · [Batches](../local-search-seo/includes/bulk.php) · [History](../local-search-seo/includes/seo-history.php) · [CSV](../local-search-seo/includes/seo-csv.php) | Capabilities, nonce, current values, confirmation, rollback |

## Hooks · 扩展点

Use an integration plugin or a staging-only snippet for experiments. Preserve existing values when your integration does not apply. Output filters run during rendering and should not make remote requests.

| Hook | Arguments in order | Contract |
| --- | --- | --- |
| [`llq_seo_output_owner`](../local-search-seo/includes/output.php) | owner, field, content ID | Return the existing owner or delegate a supported field. Manual and detected ownership can take precedence. |
| [`llq_seo_term_owner`](../local-search-seo/includes/modules/taxonomies.php) | owner, field, taxonomy | Controls term ownership separately from post IDs. |
| [`llq_seo_public_metadata`](../local-search-seo/includes/frontend.php) | content ID | Action during public output. Avoid duplicating tags already provided. |
| [`llq_seo_schema_graph`](../local-search-seo/includes/schema.php) | graph, content ID, canonical URL | Return graph nodes. Keep existing references intact. The plugin subsequently checks for duplicate entities. |
| [`llq_seo_product_data`](../local-search-seo/includes/modules/product-sources.php) | native data, content ID, post | Return product data backed by a real source. Respect a component that owns Product Schema. |
| [`llq_seo_entity_types`](../local-search-seo/includes/core/entities.php) | additional types | Add labels and optional fact fields without replacing a built-in type. |
| [`llq_seo_content_kind`](../local-search-seo/includes/core/entities.php) | inferred kind, content ID, post type | Return a registered kind. Explicit page choices take precedence. |
| [`llq_seo_entity_facts`](../local-search-seo/includes/core/entities.php) | fact rows, content ID | Return rows for the plugin to clean and validate. |
| [`llq_seo_public_checks`](../local-search-seo/includes/public-content.php) | additional checks, XPath, URL, context | Append rows containing `label`, `detail` and a supported `status`. |
| [`llq_seo_geo_findings`](../local-search-seo/includes/geo-detection.php) | additional findings, context, body, public flag | Append findings with a label, evidence and a supported status. Keep public observations separate from drafts. |

### Example · 仅在一个内容类型上让出描述

Suppose an existing catalog integration already prints the description on the public `catalog_item` post type. Verify that it does so before using this example. Replace the slug with your own. The filter does not generate a description.

```php
<?php
add_filter(
    'llq_seo_output_owner',
    static function ( $owner, $field, $id ) {
        if ( 'local' !== $owner || 'description' !== $field || ! $id ) {
            return $owner;
        }
        return 'catalog_item' === get_post_type( $id ) ? 'external' : $owner;
    },
    10,
    3
);
```

在隔离站先确认另一个组件确实会输出描述，再启用示例。分别复检一篇目标类型和一篇普通文章。目标页应只保留预期的描述，普通文章的负责方不变。若目标页变为零项，移除示例并核对其他组件。该过滤器不会创建新标签，也不会覆盖已识别的其他负责方。

## What to test before release · 发布前检查

1. Install the built ZIP on a disposable site and upgrade a copy of an earlier installation. Check settings, metadata, existing batches and redirects before and after.
2. Test admin and lower-privilege users. Submit stale and expired previews. Ensure a second editor's changes survive undo.
3. Test a normal browser load, delayed scripts and JavaScript disabled. The first undo submission must leave both the published Q&A region and batch values unchanged until explicit confirmation.
4. Check anonymous HTML and actual sitemap XML. Cover a static homepage, posts homepage, article, page, public custom post type, taxonomy, pagination, noindex and password protection. Include one known external SEO provider at a time.
5. Exercise the block and classic editors and supported builders. Check that changing a preview cannot publish the canvas or content.
6. Review the [WordPress.org Plugin Check](https://wordpress.org/plugins/plugin-check/) output separately. A green project CI run covers the public checks in this repository. It does not establish directory approval.

自托管版保留 Update URI。目录送检版会移除该头、引导、更新模块和对应联网说明。[查看官方检查命令及结果](plugin-check-1.10.0.md)。

<a id="checks-200"></a>

## 2.0.0 验收范围 · Release checks

仓库的 `python tests/verify.py` 包括 PHP 与 JavaScript 语法、双渠道打包、SEO 默认值、公开采样、新旧分工、GEO 问答边界和输入校验。单独复现可运行下列命令。

```sh
php tests/inspection-probes.php local-search-seo --geo200
php tests/inspection-probes.php local-search-seo --operations200
php tests/inspection-probes.php local-search-seo --render-evidence
php tests/seo200-defaults.php
node tests/inspection-input200.js
```

除仓库离线套件外，发行前在独立站点测试 WordPress 6.8.3 / PHP 7.4.33、7.1.4 和 7.2 / PHP 8.3.30。重点包括版本覆盖、批量返回与撤回、不同编辑权限、网址维护、XML、分工切换，以及 320、390、768、1024、1440 像素的布局。实机示例和限制见[2.0 使用说明](start-2.0.zh-CN.md#limits)。集成环境及其测试数据库不随插件发布。

The offline suite is separate from the disposable WordPress sites used for release testing. Local checks do not establish CDN freshness, search visibility or citations. A local match only identifies content to review. Tests of optional AI workflows used controlled responses and did not spend paid tokens.

<a id="checks-1220"></a>

## 1.22.0 测试与范围 · Validation and limits

- [输出冲突](../tests/output1220-probes.php)、[管理提示与多站点分工](../tests/switch1220-probes.php)、[迁移](../tests/migration1220-probes.php)已并入 python tests/verify.py。固定样本覆盖站点启用、网络启用、权限、暂停、来源变化及跳过条件。多站点采用钩子和选项夹具。
- 隔离 WordPress 7.1.4、PHP 8.3.30、MySQL 8.0.35 使用实际 Yoast SEO 26.1、Rank Math 1.0.283、All in One SEO 5.0.7、SEOPress 10.5.2、The SEO Framework 5.2.3 和 Slim SEO 4.11.7。对照同一个页面启停凌凌漆时的匿名标签，另测 Yoast 与 Rank Math 一起启用。其他组件之间的重复无法由本插件消除。
- 对四类可直接读取的来源核对支持字段、旧插件停用后读取、再次采样、撤回与后续人工变更。覆盖安装另测 WordPress 6.8.3、7.1.4 和 7.2。未验证所有主题、不同版本、语言扩展或第三方插件自定义表。

These tests check conflict prevention and migration in specific configurations. They do not establish support for running multiple SEO suites together.

<a id="checks-1211"></a>

## 1.21.1 测试与范围 · Validation and limits

- 运行 python tests/verify.py。[请求参数和选项](../tests/ai-tokens1211-probes.php)覆盖跟随模型、整数校验、旧站回退、凭据、并发保存和错误响应。另在 WordPress 核心 sodium_compat 或原生 Sodium 可用时复测保存与缓存路径。
- [网站检查](../tests/audit-performance1210.php)核对同名组与当前页批量读取。[公开报告](../tests/coverage-performance1210.php)核对数据库暂存分块、过期、旧格式以及外部缓存旁路。1.21.0 为本地性能版本，这两项改进随 1.21.1 一起发布。
- 隔离 WordPress 7.1.4 中拦截序列化的 HTTP 参数，复核单页、批量与图片建议、取消和截断。已有配置在 WordPress 6.8.3、7.1.4、7.2 从 1.20.1 覆盖升级保留。PHP 7.4 和 8.3 分别运行回归。目录构建单独检查。

The tests use controlled fixtures with no live model calls. The reported output cap is a request parameter. It cannot guarantee that a provider will accept a particular value or generate a complete reply.

<a id="checks-1201"></a>

## 1.20.1 测试与范围 · Validation and limits

- 运行 python tests/verify.py。新增[批量选择](../tests/batch-selection1201.js)、[本地展示](../tests/reference1201-probes.php)、[总览](../tests/overview1201-probes.php)、[复检](../tests/comparison1201-probes.php)及[内链](../tests/links1201-probes.php)测试。
- 可另在已安装 Playwright 和 Edge 的环境中执行 python tests/links1201-ui.py。断网复现抽样、统计与列表更新、报告切换及回退链接。
- 在 WordPress 6.8.3、7.1.4、7.2 隔离站从 1.20.0 覆盖升级，检查已有设置和 AI 选项。PHP 7.4 和 8.3 分别执行回归。目录构建单独运行 Plugin Check。

The browser fixtures use controlled responses. No production site or paid AI service is required.

<a id="checks-1200"></a>

## 1.20.0 测试与范围 · Validation and limits

- [批量 AI](../tests/ai-batch120-probes.php)覆盖权限、选择上限、凭据、用量、旧值保护和写入前重新读取。含加密响应的分支需 Sodium 和 cURL。缺少相关扩展时检查输出中的 SKIP。
- [批次公开验收](../tests/batch-verification120-probes.php)和[队列](../tests/batch-verification120.js)分别检查后端核对与前端操作。[监测](../tests/monitor120-probes.php)检查基准、变化、暂停和生命周期。[图片](../tests/images120-probes.php)对照本地资源与建议，完整覆盖需要 GD 及本地 WordPress 核心目录。
- 在 WordPress 6.8.3、7.1.4 和 7.2 隔离站从 1.19.0 安装新版。验证旧选项、标题和分工保留，新增功能没有隐式开启。PHP 7.4 和 8.3 下执行离线回归。单独检查目录版。
- 真实后台操作与匿名页面核对使用本地测试内容。模型、外部响应与缓存状态用受控样本复现，内网地址被拒时应显示未验证。

The local suite uses controlled AI and HTTP responses. It covers data flow and opt-in boundaries. It cannot predict live model accuracy, traffic-dependent scheduling or caching on any particular site.

<a id="checks-1190"></a>

## 1.19.0 测试与范围 · Validation and limits

- [AI 面板与权限检查](../tests/ai-ui119-probes.php)覆盖总开关已开但无分项、受保护内容、编辑权限及配置保密。运行 php tests/ai-ui119-probes.php 或 python tests/verify.py。
- 本地 WordPress 7.1.4 中检查设置、取消发送、候选、采用、手工修改、还原及保存后记录。另核对原生区块编辑器、凌凌漆构造器 1.11.1 和 Elementor 4.3.6。桌面浏览器测试视口为 320–1440 像素。
- 在 WordPress 6.8.3、7.1.4 和 7.2 的隔离副本中从 1.18.0 覆盖升级，核对搜索信息、输出分工、分页规则、分享记录及模型选择。目录构建单独运行 Plugin Check。

The UI tests use controlled responses and test credentials in isolated WordPress installations. They check the interaction and permissions without billing a live model or measuring its output quality.

<a id="checks-1180"></a>

## 1.18.0 测试与范围 · Validation and limits

- [标题结构](../tests/headings118-probes.php)比较编辑器、保存正文和公开 HTML。侧栏目录、导航及显式隐藏内容单独处理。无法根据 HTML 推断所有 CSS 可见性。带本地核心目录运行 php tests/headings118-probes.php /path/to/wordpress 可覆盖实际 WP HTML 解析器。
- [公开页对照](../tests/comparison118-probes.php)测试重名时效、规范网址、归档、权限范围内的分类和商品差异。通过 php tests/inspection-probes.php local-search-seo --comparison 执行。按公开层级分类比较，不跨类型、分页、变体、跳转或未验证样本。每页取最多四个直接分类，单个 Product 最多解析 24 条属性，每组最多提示四个高频差异字段。只保存名称作为对比依据。
- [结构化资料](../tests/schema118-probes.php)区分缺失、未解析和已命名的实体。跨脚本引用只在当前文档内查找。[空列表](../tests/empty118-probes.php)测试公开提示、保留的来源、排除和 HTTP 状态分离。
- 隔离 WordPress 6.8.3 / PHP 7.4.33、WordPress 7.1.4 / PHP 8.3.30 重放已存匿名页面样本。商品分类通过原列表链接还原，未复制生产数据库。没有请求外部模型，也没有对生产站做写入测试。

The tests use sampled public responses and isolated databases. They do not measure rankings, prove author identities, or imply that every product must publish the same attributes.

<a id="checks-1170"></a>

## 1.17.0 测试与范围 · Validation and limits

- [分页](../tests/archive-workflow.php)对照普通与签名响应，检查首尾页、连续链接、重复标签、分工变化和失败回退。[前台钩子](../tests/archive121-probes.php)核对筛选参数、描述转义及既有输出。隔离站使用凌凌漆构造器 1.11.0、1.11.1 与主题 1.2.3 验证目录和分类。真实 HTTP 验证装入已授权测试规则后的输出，保存与回退逻辑另用受控响应验证。
- [分享](../tests/share-batch-probes.php)检查已有标签、格式缺项及撤回。[批量范围](../tests/scope117-probes.php)验证已映射布局、权限变化和旧批次撤回。不按站点地图数量推断可编辑页面数。
- [本次渲染](../tests/render-evidence-probes.php)验证路径、查询参数、时效、身份、缓存冲突及恢复输出边界。运行 php tests/inspection-probes.php local-search-seo --render-evidence。真实 WordPress 匿名 HTTP 另测 6.8.3 / PHP 7.4.33 和 7.1.4 / PHP 8.3.30。有效回执只证明这个请求经过本站的页头渲染。
- 网站检查使用上次扫描结果。历史数字会保留到下次检查。已保存的分页规则不会自动获得新授权，1.16.0 的分享预览应重新生成。

The isolated tests cover WordPress rendering, bounded anonymous checks and the handoff and rollback paths. Archive descriptions require a compatible catalog hook. The tests do not change any production site or measure indexing outcomes.

<a id="checks-1160"></a>

## 1.16.0 测试与范围 · Validation and limits

- [表单提交](../tests/admin-submit-probes.php)覆盖请求方式、权限、校验和保存。使用隔离站验证编辑器内链、结构化规则、站点标签和团队权限的提交路径。
- [事实保护](../tests/ai-facts-probes.php)核对数值、型号、否定及适用条件的典型变化。规则有误报和遗漏，编辑仍需核实原文。它不能验证外部事实。
- [候选页](../tests/ai-related-probes.php)检查公开性、编辑权限、排除条件、已有内链和临时序号。[优化记录](../tests/ai-history-probes.php)检查用户隔离、保存标记、后续编辑、时效及公开证据。字段由外部插件负责时仍须复检实际输出。
- PHP 7.4.33 和 8.3.30 下分别执行离线套件，再加载 WordPress 的 sodium_compat 及 HTML 解析器补测。表单 50 项、事实规则 194 项、页面候选 63 项、历史记录 37 项通过。目录包在 Plugin Check 新装和更新两种模式下分别检查 36 项。
- 本地使用 WordPress 隔离站和受控模型响应验证交互与错误处理。离线测试不评估模型服务可用性、排名或流量。目录版另跑 Plugin Check。GitHub 更新包保留更新器。

Cross-page and history tests use controlled responses. Review source claims manually. No ranking, traffic or live provider result is inferred from these tests.

<a id="checks-1150"></a>

## 1.15.0 测试与范围 · Validation and limits

- [本地检查项](../local-search-seo/includes/ai-explanations.php)复用当前保存内容的检查结果。只在可用时补充单页快照中的重复描述与重点页正文入链标记。没有本地问题时不发起空解读。公开复检的来源、索引状态和 HTTP 证据继续由原有模块处理。
- [分段与确认](../local-search-seo/includes/ai-analysis.php)将段号、摘录、检查项和已有页面内容绑定到确认值。切换段落只读取本站资料。只有本次勾选「问题解读」才会附带命中的检查代号和名称。[响应校验](../local-search-seo/includes/ai-seo-model.php)要求与实际命中项对应，改写原句必须唯一，可识别的数值和单位变化会触发拒绝。语义与事实仍需人工判断。
- [原句定位](../local-search-seo/assets/ai-locate.js)只操作文本选区。构造器或编辑器无法唯一定位时回到审核过的摘录。网站检查详情只读。构造器画布与原生编辑器中未保存的正文不会自动传给模型。
- 本地隔离 WordPress 站点验证了经典和区块编辑器、凌凌漆构造器、Elementor 4.3.6、单页检查详情及窄屏界面。浏览器验证使用受控模型响应。另以两份自写示例测试官方兼容接口，验证命中缓存不会重复调用。样例不代表其他模型或网站表现。
- PHP 7.4.33 与 8.3.30 使用 WordPress 自带 Sodium 兼容层运行 AI 回归。[检查项测试](../tests/ai-explanations-probes.php)可追加 WordPress 核心目录作为参数以覆盖 HTML 标签解析。另见[分析和权限测试](../tests/ai-analysis-probes.php)与[模型校验测试](../tests/ai-model-probes.php)。目录版经过 Plugin Check 2.2.0 的 36 项本地检查，保留已说明的代码例外。GitHub 发行包保留独立更新器，此次没有发布到 WordPress.org。

Tests cover local issue labels, segment isolation, verbatim quotations, output validation, access control and reuse of matching results. Only the two new switches start off for existing 1.14.0 users who have already enabled other tasks. AI suggestions never update the body automatically. See the [English user guide](guide.md#ai-review).

<a id="checks-1140"></a>

## 1.14.0 验证与限制 · Validation and limits

[AI 配置和数据发送说明](ai.zh-CN.md) · [English guide](guide.md#ai-review) · [版本日志](../CHANGELOG.md)

| 入口 | 代码和回归 |
| --- | --- |
| 管理员接入与五项偏好 | [设置](../local-search-seo/includes/ai-connection.php) · [请求](../local-search-seo/includes/ai-client.php) · [连接测试](../tests/ai-probes.php) |
| 单页分析 | [权限、摘录与缓存](../local-search-seo/includes/ai-analysis.php) · [每日次数](../local-search-seo/includes/ai-usage.php) · [权限回归](../tests/ai-analysis-probes.php) |
| 模型输出 | [提示与校验](../local-search-seo/includes/ai-seo-model.php) · [异常响应测试](../tests/ai-model-probes.php) |
| 编辑器与网站检查 | [面板](../local-search-seo/includes/ai-editor.php) · [交互](../local-search-seo/assets/ai-editor.js) |

- 在隔离 WordPress 中关闭全部单项，检查文章和网站检查详情没有分析入口。只启用标题后，在旧窗口提交额外任务，核对服务器拒绝且不占次数。用编辑权限不足的账户复测。启用后先预览，取消确认，此时服务商不应收到页面。
- 在测试站分别验证采用、还原、随后人工修改、缓存复用、强制重算以及次数耗尽。测试已覆盖原生编辑器、凌凌漆构造器和 Elementor 4.3.6 的主要交互。构造器截图和交互测试使用受控服务响应，隔离环境不执行构造器后台联网更新。未对所有主题、第三方服务与构造器版本作兼容保证。
- 本机回归使用 PHP 7.4.33 和 8.3.30，配合 WordPress 自带 Sodium 兼容层。AI 测试可直接运行，无需密钥。若 CLI 缺少加密实现，测试会验证禁止明文降级并标明跳过的加密场景。完整验证请启用 Sodium。单独用一个自写的非敏感测试样本验证了官方服务的一次合并分析和命中缓存，不公开密钥或账号数据。
- 用量锁在每站的 options 表内借助唯一键申请，锁定期间不保持数据库事务。为保证并发互斥，使用了两处带说明的原子 SQL 和一处按租约删除。额度预扣用于防止超时重试导致超支，实际付费以服务商账单为准。原插件仍不主动轮询、生成或发布 AI 内容。
- 目录构建用 Plugin Check 2.2.0 的 36 个检查项在 new 和 update 模式无报告问题。GitHub 版包含自己的更新器。本次没有提交新的 WordPress.org 审核文件。

GitHub Actions runs the offline probes. It does not call the model provider. Test a service only with consent, a limited token and a non-sensitive excerpt. When upgrading from the local connection preview, verify that the credential stays readable and the five new feature switches stay off.

<a id="checks-122"></a>

## 1.12.2 验证与限制 · Validation and limits

[界面操作教程](tutorial.zh-CN.md) · [升级与回退](updates.md) · [GitHub release](https://github.com/bpvips/007SEOGEO/releases/tag/v1.12.2)

- **界面源码**　[品牌栏](../local-search-seo/includes/brand.php)、[总览](../local-search-seo/includes/overview-visuals.php)、[动效偏好](../local-search-seo/assets/motion.js)和[总览画布](../local-search-seo/assets/orbit.js)。插件版本为 1.12.2。资源后缀 `-ui2` 用于刷新早期同号预览的后台资源缓存。构建器只允许本地品牌文件和既有运行资源进入安装包，教程与截图留在仓库。
- **代码与安装**　PHP 7.4.33 / 8.3.30 下执行本页离线检查。隔离站本地 ZIP 覆盖测试使用 WordPress 6.8.3 + PHP 7.4.33（从 1.12.1 升级）及 WordPress 7.1.4 + PHP 8.3.30（从同号早期预览替换）。检查插件激活、原有标题、Schema 开关、Robots 分工和新资源标识。
- **实机范围**　Chrome 隔离测试站执行 162 项界面检查、32 项本轮交互检查及 17 项资源隔离检查。布局覆盖 11 个页面的 320、360、390、600、768、820、1024 和 1440 像素视口。匿名检查首页、文章、商品和普通页面未发现新增后台品牌或动效资源。构造器验证了凌凌漆建站构造器的面板开合。
- **可复验步骤**　同一标题在短文本与长文本间切换，检查「查看全文」是否按需出现。用键盘展开缺少 Alt 的证据。切换附加复检选项，提交前查看请求次数。关掉总览动效后刷新，再打开系统减少动态效果。选择两个同名页面预览批量标题，返回后确认原值不变。
- **边界**　实机环境使用 SQLite 和本地示例内容，复检界面采用受控 HTML 样本。窄屏视口不能替代所有实体设备测试。上述本地浏览器检查不属于 GitHub Actions 的自动化项目。目录版在 Plugin Check 2.2.0 的 36 项检查中以 new、update 两种模式均无报告问题。GitHub 版保留更新器，目录规则会报告 `plugin_updater_detected`。没有在本次发布中提交目录包。

The GitHub asset is built from this tagged source. Verify the [download checksum](updates.md#checksum) and compare the archive to a clean build. The UI exercise used an isolated WordPress installation, controlled HTML samples and Chrome viewport emulation. Repository CI runs offline probes separately. The directory build omits the update checker. Local tool results do not imply WordPress.org approval.

<a id="checks-121"></a>

## 1.12.1 验证与限制 · Validation and limits

Run python tests/verify.py and php tests/seo197-boundary.php. The verification script now includes archive routing, signed preview fixtures, cancellation, cache-sample isolation, disabled image map states and memory pressure.

- Archive pagination only accepts observed single-key page links on a public post type or term archive. The administrative preview validates the first page and every continuation up to the supplied last page. A fresh rendering receipt is bound to the site, archive, parameter and page. Existing canonical tags, HTTP Link declarations, blocking robots directives, competing pagers, mixed filters, unsupported routes and stale previews stop the operation. A preview is never a published grant.
- The settings page uses sequential anonymous requests to the same site, with one request on the first page and up to two per continuation. Explicit confirmation rechecks page 2 before and after saving. A failed verification triggers a guarded rollback. Recheck after changing the theme, plugin set, routes or page count. No request is issued by the pagination output hook.
- WordPress 7.1.4 with PHP 8.3.30 and a page builder completed 352 pages at 64 MiB in the SQLite fixture. A deliberately oversized item triggered a resumable 409. WordPress 6.8.3 with PHP 7.4.33 completed a separate 39-page fixture. These results are fixture-specific.
- Twenty-five isolated anonymous HTTP checks cover the frontend with fixture approvals. The end-to-end approval and rollback tests use controlled HTTP responses. Private loopback requests stay blocked by the production transport. Public cache observations are separate from permissions and proof of a fresh render.
- Plugin Check 2.2.0 · All 36 registered stable checks on the directory package in new and update modes returned no findings. The GitHub build retains its updater, which is not allowed in the directory build. The existing inline exceptions are described below. No new PHPCS exemptions in this patch.

<a id="checks-112"></a>

## 1.12.0 验证与限制 · Validation and limits

Use the build commands above. The public repository includes offline assertions and both packaging templates. Real-site fixture data stays outside the release.

- Run python tests/verify.py on PHP 7.4 and 8.3. It runs the shared PHP/JS crawler fixtures, inspection, sitemap, pagination, sharing, image, image index, structured data and updater probes. Also run php tests/seo197-boundary.php. For HTML API tests pass the root of a WordPress core source tree to php tests/image-probes.php.
- 检查抓取规则时分别验证中文路径、百分号编码、多个专属组和通用组。核对响应头与文档内的索引声明，确认特定爬虫 noindex 保留范围。测试 HTTP Link 中带引号的逗号、跳转前后以及 HTML base。自动检测不改变输出分工。
- The device test uses controlled responses including a redirect, stale cache, missing content and scoped noindex. It does not run a phone browser, JavaScript or a real search crawler. The two request profiles are ordinary desktop/mobile user agents. No new outside service is required.
- Admin and anonymous HTML smoke tests used local WordPress 7.1.4 on SQLite with PHP 8.3.30 and two themes. On 301 image-bearing fixture posts, the image provider produced 100/100/100/1 entries. A three-process run advanced only one chunk. The measured peak was 54 MiB for the first worker versus 70 MiB in the previous full scan. This spreads DB work across requests and can increase total queries. The separate 10,000-row test uses a query fixture. It checks progress, edits, cache eviction and link coverage.
- 已有 133 条逐行 PHPCS 说明。另两处限定在 pagination.php 的公开过滤器 local_search_seo_pagination_keys 与 local_search_seo_listing_rule。这两个名字使用完整插件目录名的下划线形式，1.11.0 已公开。自动前缀检测按出现频次推断，曾对此报告两项警告。为保持旧站集成，本次逐行注明原因。没有整项关闭检查。
- Official Plugin Check 2.2.0, 36 registered checks, new and update modes for the WordPress.org ZIP. The GitHub ZIP intentionally retains its self-hosted updater. Directory checking cannot establish manual approval. The submitted 1.10.0 file is separate.

<a id="checks-111"></a>

## 1.11.0 验证与限制 · Validation and limits

- PHP 7.4.33 / 8.3.30 · Run python tests/verify.py and php tests/seo197-boundary.php. The suite includes 100 pagination, 25 image and 47 sharing batch assertions. Run php tests/image-probes.php with a path to WordPress core to include three additional HTML API tests. WordPress 6.8.3 and 7.1.4 source trees were used for the parser checks.
- WordPress 7.1.4 / PHP 8.3.30 · Isolated SQLite site with a test listing, Twenty Twenty-Five and the Linglingqi theme. Compared 18 anonymous HTTP responses across the two themes, including opt-in, page range, filters, field delegation and removal. Tested admin hooks, permissions, nonce and stale preview handling. The sharing probes use controlled HTTP fixtures. The real AJAX smoke test used an inaccessible loopback target to check safe failure. No customer sites were changed.
- Plugin Check 2.2.0 / WP-CLI 3.0.1 · WordPress 7.1.4, PHP 8.3.30. All 36 registered stable checks, including runtime checks. Directory ZIP in new and update modes returned no findings. GitHub ZIP in update mode produced only plugin_updater_detected for the intentional Update URI. The 133 existing inline PHPCS exceptions remain. See the [prior review](plugin-check-1.10.0.md). Tool results do not imply directory approval.
- The directory build uses tests/wordpress-org-readme.txt and the 007SEOGEO display name. The shared plugin directory remains local-search-seo. The GitHub build includes the self-hosted updater. Install only one build.

本版仅在管理员确认或站点集成明确提供主列表规则后调整动态分页。通过 local_search_seo_pagination_keys 扩展数字参数名仅供识别。local_search_seo_listing_rule 接收规则数组、内容编号和参数名，需要 primary=true、匹配的 key 和整数 total。不要直接把请求值当总页数。内链报告仅沿实测链接合并分页。无法读取的子图不产生缺失结论。

## 1.9.9.2 扫描回归 · Scan regression

在隔离的 WordPress 站上准备 240 篇已发布且正文以 H3 起始的历史文章，前 50 篇各含约 350 KB 的构造器元数据。启用站点可见性，限制单次 PHP 请求为 64 MiB。用独立请求逐批推进，验证进度连续，结束后比较报告、编辑器、公开页面和原文。另测 H2 → H4、H2 → H3 → H4 → H2、外部输出分工、旧进度和失效令牌。避免在生产站批量造数据。

On the isolated WordPress 7.1.4 / PHP 8.3 SQLite fixture, the 1.9.9.1 scan exhausted the 64 MiB limit. Version 1.9.9.2 completed the scan with a peak of 54 MiB per batch. A separate synthetic 85,234-row report exercised the first and last segments. These figures describe the fixture only. They do not establish the cause of an outage on another site.

## 1.10.0 兼容验证 · Compatibility

With a theme or catalog using the llq_theme_description_meta_tag filter, test an article with an excerpt and a product with and without an excerpt. Verify one description in anonymous HTML. Retest with manual delegation. Compare core sitemap XML before exclusion, after exclusion and after restoring eligibility. Confirm that the page itself stays indexable. The offline inspection suite also replays 50 conflicting pages, expires the cache and checks that only verified direct responses resolve findings.

## 发布在线更新 · Shipping an update

[更新模块](../local-search-seo/includes/updates.php) 只识别官方仓库中标为 Latest 的正式发行版。使用 vX.Y.Z 标签，先创建草稿，上传 007SEOGEO-X.Y.Z.zip 和同名 .sha256，核实 ZIP 顶层为 local-search-seo 且 GitHub 提供 sha256 摘要，再发布。版本要求改变时同步修改入口文件和下方发行说明中的两行。不要替换已发布附件，修正时递增版本号。插件启用且目录保持原名时加载检查逻辑。

Publish a stable GitHub release tagged vX.Y.Z. Attach the installable ZIP and checksum before marking it Latest. Keep the filename, folder and version headers aligned. Add these plain lines matching the plugin header to the release notes.

```text
Requires WordPress: 6.8
Requires PHP: 7.4
```

## Licensing · 许可与署名

The project is distributed under [GPL v3](../LICENSE). Preserve [upstream credits](../local-search-seo/readme.txt), including the notices in [frontend.php](../local-search-seo/includes/frontend.php) and [excerpt.php](../local-search-seo/includes/excerpt.php). Include the source and licensing details for any third-party material you add.
