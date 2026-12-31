<div align="center">
  <img src="local-search-seo/assets/brand-mark.svg" width="78" alt="凌凌漆">
  <h1>007SEOGEO · 凌凌漆 SEO + GEO</h1>
  <p><strong>在 WordPress 里检查网站、优化页面，核对访客真正收到的搜索信息。</strong></p>
  <p>WordPress 6.8+　 ·　 PHP 7.4+　 ·　 GPL v3　 ·　 简体中文后台</p>
  <p><a href="https://github.com/bpvips/007SEOGEO/releases/download/v2.0.0/007SEOGEO-2.0.0.zip"><strong>下载 2.0.0 安装包</strong></a>　 ·　 <a href="docs/tutorial.zh-CN.md"><strong>图文教程</strong></a>　 ·　 <a href="docs/features.zh-CN.md">全部功能</a>　 ·　 <a href="docs/ai.zh-CN.md">AI 使用指南</a>　 ·　 <a href="CHANGELOG.md">更新日志</a>　 ·　 <a href="README.en.md">English</a></p>
</div>

![首次使用时可以直接检查已发布页面，也可以先查看可选设置](docs/images/2.0.0/first.png)

*WordPress 7.2 隔离站实机截图。示例内容来自测试站，地球动画仅为界面效果。*

**你已经改了标题，访客为什么还看到旧的？** 打开「SEO 优化 → 公开页面复检」，输入本站网址。把保存的预览、负责输出的组件和匿名请求收到的 HTML 放在一起看，就能判断下一步该查编辑器、主题、其他 SEO 插件还是缓存。

007SEOGEO 适合用 WordPress 运营企业官网、外贸独立站、内容站和商品目录的站长、编辑、开发者及代运营团队。站内分析和问答整理无需 AI 账号或外部 API 密钥。

## 2.0 从一篇已有内容开始

1. **打开一篇文章或商品。** 查看搜索预览下方的标题、描述来源。满意时保留自动跟随，需要特别措辞时只改一个字段。
2. **在 GEO 优化中点「检查内容」。** 先看现有回答、参数与出处。点「定位原文」回到对应段落，无需先登记问答或接入模型。
3. **检查访客能看到什么。** 在「公开页面复检」填本站链接，或选内容编号。首页填 `0`，每次最多 3 页。值相同也要看是谁负责输出。

[跟着实机截图操作](docs/start-2.0.zh-CN.md) · [升级和回退](docs/updates.md) · [测试范围和局限](docs/development.md#checks-200)

> 正在试用同版本的 2.0.0、r1、r2 或 r3？请备份后上传正式 ZIP，选择覆盖当前版本。WordPress 不会为相同版本号重复提示升级。

## 已经装了其他 SEO 插件？

建议只由一款主 SEO 插件输出标签。凌凌漆检测到已启用的 Yoast SEO、Rank Math、All in One SEO、SEOPress、The SEO Framework 或 Slim SEO 时，会暂停自身重叠的 SEO 标签和地图调整。检查和迁移仍可用，不会替你停用插件或删除资料。**只安装、未启用的旧插件不会触发暂停。**

换用凌凌漆时先备份，进入「SEO 优化 → 批量修改 → 旧插件迁移」，分批预览、确认、核对。再去 WordPress 插件页手动停用旧插件，清除页面缓存并复检代表页和地图。请保留旧插件文件及原始数据，直到结果确认。

[切换步骤与字段范围](docs/guide.zh-CN.md#switch-seo) · [迁移页面截图](docs/images/1.22.0/migration-yoast.png) · [English guide](docs/guide.md#switch-seo)

## 先改哪一页？

进入「SEO 优化 → 网站检查 → 公开网址检查」，让浏览器按站内清单取样。看到一组有问题的网址时，先核对它们是否共用模板。

- **内容与归档重复**　对照具体页面和分类目录里的相同搜索标题或描述，再去实际负责的组件调整。
- **主标题与层级**　识别模板与构造器同时显示的主标题。相似的列表卡片放在一起核对，避免逐条改商品名。
- **商品属性待核对**　查看本轮同类商品常见的属性名和样本依据。没有可靠资料时可以留空。
- **空分类入口**　进入「内链与死链」，从仍指向空列表的页面着手。分类返回 200 时不会因为商品暂缺而被当作 404。

[检查与处理教程](docs/guide.zh-CN.md#public-comparison) · [验证范围](docs/development.md#checks-1220)

## 目录第二页缺少规范网址时怎么处理？

先打开实际的第 2 页，把完整网址填到「系统设置 → 公开输出 → 类型目录、分类与标签分页」。确认总页数，按需勾选标题或描述页码。插件会逐页核对可见链接、标签和模板支持。只有确认后才处理这组分页。可单独恢复默认。

- [分页操作与兼容条件](docs/guide.zh-CN.md#目录和分页) · [核对分享标签与缓存证据](docs/guide.zh-CN.md) · [本版测试边界](docs/development.md#checks-1220)

## 怎样处理一批页面

1. 在「SEO 优化 → 批量修改」选 1–20 页。可以沿用模板，也可以先启用[批量 AI](docs/ai.zh-CN.md#batch-ai)，预览每页材料与预计请求数。逐项编辑、勾选和确认。默认跳过已手填的字段。
2. 在批次里点「开始验收」，按匿名访客收到的 HTML 和响应头核对。出现差异时先检查缓存和输出分工。撤回后可以再次核对。
3. 把高价值页面加入[重点页监测](docs/guide.zh-CN.md#seo-operations)，最多 12 页，由 WP-Cron 每小时轮查其中一页。它只请求本站，不调用模型。低访问量站点执行时间可能推迟。
4. 在「图片说明」核对正文里的本地图片资源。需要[看图起草 Alt](docs/ai.zh-CN.md#image-ai)时，单独打开图片开关，检查小图后逐张确认发送。装饰图片无须机械补全。

[查看批量操作截图](docs/images/1.20.0/batch120.png) · [操作教程](docs/guide.zh-CN.md#seo-operations) · [English walkthrough](docs/guide.md#seo-operations)

## 可选的 AI 优化

**需要解除原来的 2,000 Token 上限？** 在「系统设置 → AI 接入 → 今日用量 → 单次输出 Token」把「单页与批量 SEO」改成「跟随模型」并保存。插件将省略请求中的 max_tokens。实际长度仍受模型和服务商限制。[设置截图与注意事项](docs/ai.zh-CN.md#output-tokens)

**接入已启用，编辑器却找不到 AI？** 打开「系统设置 → AI 接入」，检查是否至少勾选一项功能。点击「添加常用三项」可一并选择标题建议、描述建议和内容诊断。保存后刷新编辑页，展开「AI 页面分析」。保存设置不会调用模型。

**只想要标题建议，就只打开标题开关。** 在「系统设置 → AI 接入」选择凌凌漆官方或兼容接口，保存密钥和模型，勾选需要的功能。标题、描述、关键词、搜索意图、内容诊断、问题解读、正文改写、智能内链和主题重叠可分别开启，新站默认全部关闭。原来的扫描和 GEO 正文核验仍无需模型。

[配置与费用说明](docs/ai.zh-CN.md) · [查看功能选择](docs/images/1.19.0/settings.png) · [核对发送内容](docs/images/1.19.0/editor.png) · [采用与还原](docs/images/1.19.0/adopt.png)

**想找一篇合适的内链？** 从[候选页](docs/ai.zh-CN.md#related)中勾选要对照的页面，在当前文章定位原句。也可以比较两篇文章各自适合回答什么问题。主题接近只能提示复核，不能证明它们正在争夺排名。

**改完后怎样确认？** 保存采用的标题或描述后，再对标准地址做一次公开复检。展开[我的优化记录](docs/ai.zh-CN.md#history)，就能区分已保存、实际一致、输出不同和证据不足。

**想知道怎样改？** 选择「问题解读」查看本站检查项的影响和下一步。选择「正文改写」逐句对照，点击「定位原句」查上下文。长文章可以单独选一段。复制建议不会改写或发布页面。

<details>
<summary>展开问题解读和改写示例</summary>

![对照原句、建议文本和修改理由，附定位及复制入口](docs/images/1.15.0/review.png)

*隔离 WordPress 测试站，使用受控示例响应。*

</details>

## 从你的任务开始

| 想解决的问题 | 打开这里 |
| --- | --- |
| 想用 AI 辅助一篇文章，并限制每天的调用 | [选择任务、检查摘录和还原建议](docs/ai.zh-CN.md) |
| 第一次安装，想先检查首页 | [从下载到第一次复检](docs/tutorial.zh-CN.md#install) |
| 同一页出现两条描述，或设置已保存却没生效 | [核对字段分工](docs/tutorial.zh-CN.md#owner) |
| 两个页面用了同一个搜索标题 | [跟着实例预览、批改和撤回](docs/tutorial.zh-CN.md#batch) |
| 想在编辑文章时预览 Google 和百度结果 | [单篇优化与编辑器](docs/tutorial.zh-CN.md#edit) |
| 网站检查完成，公开输出却未验证 | [区分三种检查](docs/tutorial.zh-CN.md#audit) |
| 站点地图打不开、分页重复、旧链接失效 | [地图与网址维护](docs/tutorial.zh-CN.md#sitemap) |
| 想让产品参数、品牌事实和答案更易核对 | [从已有内容定位事实与答案](docs/start-2.0.zh-CN.md#geo) |
| 旧站升级、迁移、排查记录 | [升级与回退](docs/updates.md) · [运行记录与排障](docs/operations.zh-CN.md) |

## 四个工作区

| 工作区 | 主要能力 |
| --- | --- |
| **优化总览** | 查看进度、优先任务、复检样本和可见性。点击具体问题进入对应页面。 |
| **SEO 优化** | 网站检查、匿名复检、搜索预览、重复标题与描述、标题层级、内链、图片、结构化数据、分享标签、批量修改、导入导出、跳转及 404。 |
| **GEO 优化** | 从已有正文、列表、表格和支持的构造器读取线索，定位问题与原文，比较保存内容和匿名页面。需要时才编辑问答。 |
| **系统设置** | 首页与可见性、按字段分配输出、网站主体和机构资料、模板、站点地图、AI 接入、清理策略。 |

在 WordPress 原生编辑器及兼容的构造器中，也可以处理单篇内容。支持情况取决于内容类型、字段来源、编辑权限和构造器版本。详见[功能与兼容范围](docs/features.zh-CN.md)。

## 为什么要把预览、分工和实测分开

- **定位修改入口。** 模板可以生成预览，但最终标签可能由主题、Yoast SEO 或 Rank Math 提供。普通复检只记录证据，不会替你切换负责方。
- **保留不确定性。** 报告分别说明有没有收到 HTML、缓存时效是否确认、哪些字段可对照。站内检查进度达到 100% 也不能证明每个公开页面都正确。
- **可以先试一页。** 批量修改先给出逐字段对照。撤回时跳过后续人工改动。GEO 问答只更新插件写入且未被改动的区域。
- **区分内容质量和平台表现。** 结构化数据、标题预览及出处检查用于发现可修正的问题。插件不提供实时排名、外部 AI 引用监测或收录保证。

[适用场景与取舍](docs/why.md) · [中文操作手册](docs/guide.zh-CN.md) · [完整文档中心](docs/README.md)

<details>
<summary><strong>查看公开复检与手机界面</strong></summary>

![公开复检按行展示采样时预览、公开实测和结论](docs/images/1.12.2/recheck.png)

<p align="center">
  <img src="docs/images/1.12.2/mobile.png" width="30%" alt="窄屏总览">
  <img src="docs/images/1.12.2/audit-mobile.png" width="30%" alt="窄屏网站检查">
  <img src="docs/images/1.12.2/settings-mobile.png" width="30%" alt="窄屏首页设置">
</p>

手机画面采用浏览器窄屏视口，公开复检图来自受控 HTML 样本。

</details>

<a id="install"></a>

## 安装与首次检查

1. 备份站点文件和数据库。下载 [007SEOGEO-2.0.0.zip](https://github.com/bpvips/007SEOGEO/releases/download/v2.0.0/007SEOGEO-2.0.0.zip) 与 [SHA-256 校验文件](https://github.com/bpvips/007SEOGEO/releases/download/v2.0.0/007SEOGEO-2.0.0.zip.sha256)。GitHub 的 **Source code** 和 **Code → Download ZIP** 包含整个仓库，上传插件时请选择发行附件。
2. 在 WordPress 选择「插件 → 安装插件 → 上传插件」，上传并启用。已有安装时选择替换，保留目录名 `local-search-seo`。
3. 进入「凌凌漆 SEO + GEO → SEO 优化 → 公开页面复检」，选「内容编号」并填 `0` 检查首页。也可以填写一条本站公开网址。
4. 在「网站检查」查看其他页面。第一次修改只选一页，保存后重查原网址，核对标题、描述和实际标签数量。

公开复检需要 DOM、mbstring、cURL 及服务器可访问的本站公开地址。内网开发环境仍可先检查已保存正文。匿名复检不会执行页面 JavaScript。[查看网络要求和排障](docs/operations.zh-CN.md)

## 版本与更新

**2.0.0** 把自动搜索预览和原文核对放在日常编辑步骤中。保留已有手填值、第三方输出保护和批量撤回。[2.0 上手](docs/start-2.0.zh-CN.md) · [切换教程](docs/guide.zh-CN.md#switch-seo)

- GitHub 渠道从 1.9.8.1 起可在「插件 → 已安装插件」点击「检查更新」。更早版本建议先手动上传一次。插件沿用 WordPress 自动更新策略。
- [本次发行说明](https://github.com/bpvips/007SEOGEO/releases/tag/v2.0.0) · [历史版本与迁移提示](docs/history.zh-CN.md) · [所有安装包](https://github.com/bpvips/007SEOGEO/releases) · [版本日志](CHANGELOG.md)

## 数据与隐私

只有在管理员确认后才会读取模型、测试连接或把单页预览中的字段和摘录发往所选 AI 服务。勾选问题解读时还会附上已展示的本地检查项代号和名称。跨页分析额外发送勾选页的临时序号、名称、目标词、摘要和链接状态。站内加密保留本人每页最近 8 次成功分析摘要，最长 30 天。批量分析按页发送已核对的材料。看图建议会发送重新编码的小图，请勿选择敏感图片。服务商可见服务器 IP，调用可能计费。密钥加密保存在当前站点，默认全站每日 20 次分析。建议由编辑核对并选择是否采用。详见[数据发送与用量](docs/ai.zh-CN.md)。

配置、检测记录、草稿和修改历史保存在 WordPress。公开复检访问本站，可能经过主机或 CDN。GitHub 版检查更新和下载安装包时访问 GitHub。启用 404 记录前请核对路径是否含敏感信息。卸载默认保留数据，选择清理也会保留已发布正文。详见[数据去向、保留期限及故障排查](docs/operations.zh-CN.md)。

<a id="verify-and-build"></a>

## 开发与贡献

从仓库根目录执行以下命令，需要 PHP、Node.js 和 Python 3。构建脚本要求输出文件名尚不存在。

```sh
python tests/verify.py
php tests/seo197-boundary.php
python tests/build-release.py 007SEOGEO-2.0.0.zip
```

[开发者指南](docs/development.md) · [CI 检查](https://github.com/bpvips/007SEOGEO/actions/workflows/plugin-checks.yml) · [贡献与反馈](CONTRIBUTING.md) · [提交问题](https://github.com/bpvips/007SEOGEO/issues)

作者 [凌凌漆](https://bpvips.com/) · [GPL v3](LICENSE)。部分元数据和摘要逻辑改编自 [Slim SEO 4.11.7](https://github.com/elightup/slim-seo/tree/2eb2e8e962ea6f4b025dc29e1f164940cd4ff945/src/MetaTags)，Copyright (C) 2010–2025 Tran Ngoc Tuan Anh。[上游版权说明](local-search-seo/readme.txt)

**English** · Audit saved content, compare anonymous HTML with your SEO settings, and review sourced answers in WordPress. [English overview](README.en.md) · [User guide](docs/guide.md) · [Upgrade and rollback](docs/updates.md)
