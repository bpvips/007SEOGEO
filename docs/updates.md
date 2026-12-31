# 更新与回退 · Updates and rollback

[中文首页](../README.zh-CN.md) · [English home](../README.md) · [版本日志 / Changelog](../CHANGELOG.md)

适用版本 2.0.0 · Self-hosted WordPress release

| 文件 / File | 用途 / Use |
| --- | --- |
| [007SEOGEO-2.0.0.zip](https://github.com/bpvips/007SEOGEO/releases/download/v2.0.0/007SEOGEO-2.0.0.zip) | 可安装的插件包 · Installable WordPress plugin |
| [007SEOGEO-2.0.0.zip.sha256](https://github.com/bpvips/007SEOGEO/releases/download/v2.0.0/007SEOGEO-2.0.0.zip.sha256) | 校验文件 · Checksum file |
| [v2.0.0](https://github.com/bpvips/007SEOGEO/releases/tag/v2.0.0) | 发行说明与源码 · Release notes and source |

## 中文 · 先做一次可回退的升级

### 2.0.0 升级提示

从 1.22.0 可以直接升级。先备份数据库与插件目录。更新后核对首页、文章或商品，再复检访客页面。自动值不会批量写入文章。手填内容、分工和可选 AI 设置继续沿用。

**2.0.0 内测版**　包括 r1、r2、r3 和早期同号包。WordPress 只提示更高版本，需手动上传顶部的正式版 ZIP 并选择覆盖。刷新后台后，正式包的资源标记为 `2.0.0-release`。

| 当前情况 | 建议操作 |
| --- | --- |
| GitHub 版 1.9.8.1 至 1.22.0 | 直接检查更新或上传本页 ZIP。升级后核对开关、每日上限和编辑器入口 |
| 本地接入测试版 1.13.0 | 保留原连接，新增单项默认关闭。请逐一确认是否开放。无需去 GitHub 寻找 1.13.0 安装包 |
| 1.9.8 或更早 | 先核对摘要并手动替换一次 |
| 目录渠道 | 两个渠道共用目录名。覆盖会切换更新来源。要保留 WordPress 自有更新渠道，请勿用 GitHub 版覆盖 |

回退前先暂停重点页监测。若要还原 SEO 信息或图片说明，先在当前版本按批撤回。备份后上传 [1.22.0 发布包](https://github.com/bpvips/007SEOGEO/releases/tag/v1.22.0) 覆盖，无需卸载。换回旧代码不会还原已保存的字段。

从更早版本跨级升级时，请重新抽查归档分页和图片子地图，检查 WordPress 计划任务能否运行。图片子地图首次生成时可能暂时返回 503。若需回到 1.12.0，先移除不再需要的归档分页规则，停用当前版以取消图片刷新任务，再覆盖旧包并启用。详见[版本沿革](history.zh-CN.md)。

### 升级前

- 确认 WordPress 6.8+、PHP 7.4+。为公开复检准备 DOM、mbstring、cURL 和可从服务器访问的本站公开地址。
- 保留当前 **插件文件和完整数据库备份**。本站字段 CSV 和规则 JSON 只覆盖部分资料。旧版本早于首个 GitHub 发行版时尤其要保留原安装包。
- 记下当前版本、启用的 SEO 插件、字段分工、首页类型及卸载策略。记录首页、一篇文章、一张普通页面和一个商品或服务页的公开标签数量与内容。记录实际可用的 Sitemap 地址。
- 等待正在进行的批次结束。保留尚未提交的编辑，升级后重新打开编辑器和生成预览。优先在测试站演练。

### 后台在线更新

1.9.8 的「立即更新」及批量更新可安装新版，但旧版在这两条路径上跳过了插件自身的 SHA-256 检查。1.9.8.1 已修正，建议首次覆盖前按本页步骤手动核对摘要。

1.9.7 及更早版本需上传一次新版安装包，1.9.8 用户也建议先核对摘要并上传本版，选择替换现有插件并保持启用。从 1.9.8.1 起，在「插件 → 已安装插件」点击「检查更新」，发现新正式版后可点「立即更新」。多站点请到网络管理后台操作。升级前备份数据库和插件文件。

从 1.9.9.2 起，普通后台更新列表只读取本地缓存。WordPress 定时任务或管理员主动检查时查询 GitHub 正式版。禁用 WP-Cron 且未安排替代任务的站点请主动检查。插件不主动开启自动安装，已有的 WordPress 自动更新策略继续有效。普通检查结果缓存 6 小时，失败后缓存 10 分钟。「检查更新」会直接刷新。无权限、禁用文件修改、目录改名、插件停用或未在网络后台加载插件时，可能没有入口。

**网络与校验**　检查时访问 api.github.com，安装时访问 github.com 及 GitHub 下载服务器。GitHub 可见服务器 IP 和更新客户端标识。插件不随请求附加站点网址、正文、配置或登录凭据。安装前核对指定仓库、版本、文件名、大小、GitHub 提供的 SHA-256、插件目录和环境要求。摘要用于校验文件完整性，不能替代独立签名。无法确认新版本时检查网络、TLS 证书或 GitHub 请求限额。校验失败请停止安装，重新检查正式版和文件来源。

### 首次覆盖或手动升级

1. 到 [Releases](https://github.com/bpvips/007SEOGEO/releases) 对照目标版本。在 Assets 下载可安装 ZIP 和校验文件。
2. 按下方命令核对下载的文件。若结果不符，停止安装并重新下载。
3. 在「插件 → 安装插件 → 上传插件」选择 ZIP。如果 WordPress 识别到同名安装，核实目录为 `local-search-seo`，选择使用上传版本替换。不要先删除旧插件。
4. 打开已安装插件列表，确认版本和启用状态。刷新旧后台标签页。请勿同时启用重命名的第二份副本。

### 核对结果

| 核对项 | 通过条件 |
| --- | --- |
| 首页与编辑器 | 已填设置未丢失。手填、自动生成及外部负责的状态符合升级前记录 |
| 公开响应 | 样本网址、跳转目标、标题、描述、Canonical、Robots 和图谱符合预期。未开启的分享组没有意外输出 |
| 地图与路由 | 原有效 XML 入口可读，旧跳转仍抵达正确目标，没有循环或意外 410 |
| 批次与正文 | 已应用批次可查，已发布问答保留。只在测试站验证写入和撤回 |
| 缓存 | 区分已收到 HTML 和已经确认新版本输出。缓存时效未知时，先核查源站与代理 |

### 回退顺序

一旦发现重要页面异常 noindex、错误 Canonical、无法访问或正文被误改，暂停进一步批量操作，保存受影响网址和证据。先在新版中撤销不保留的批次和分享授权，核对站点验证值、结构化模板及团队角色。再用保留的旧版文件覆盖同一插件目录。回退文件不会撤销数据库改动。

回到 1.9.6.1 时，旧版可能无法读取大站的压缩趋势缓存。可等待相关临时缓存失效，随后重新检查。若旧版本早于 1.9.5，应先核对并停用不兼容的 302、307 和 410 规则。恢复数据库前需保护备份之后出现的订单、文章和其他业务数据。回退后重做同一组公开复检。

## English · Upgrade checklist

**Version 2.0.0.** Upgrade directly from [1.22.0](https://github.com/bpvips/007SEOGEO/releases/tag/v1.22.0). If you installed a previous 2.0.0 test ZIP, back up, upload the release asset manually and replace the existing plugin. Refresh the admin screen and check for the asset identifier `2.0.0-release`. Retest a representative page. To roll back, undo unwanted imports, back up and reinstall the earlier ZIP without uninstalling.

**Before updating.** Verify WordPress 6.8+, PHP 7.4+, the required extensions and public connectivity. Keep the current plugin files and a full database backup. CSV and JSON exports cover only selected records. Keep your own old ZIP, particularly for versions predating the first GitHub release.

Record the homepage mode, active SEO components, field assignments, uninstall policy and working sitemap address. Capture the current public output of the homepage, an article, a page and a product or service. Finish active batches and preserve unsaved work. Rehearse on staging.

**Online updates.** For 1.9.7 and earlier, upload the new plugin ZIP once and replace the existing installation. Keep it active. On 1.9.8, we recommend a verified manual upload as well. From 1.9.8.1, use **Plugins → Installed Plugins → 检查更新** (Check for updates), then **Update now** when a newer stable version is available. Use Network Admin on multisite. Back up your database and files first.

During native scheduled or explicit manual checks, the plugin queries api.github.com for the latest stable release. Successful responses are cached for six hours and failures for ten minutes. The plugin link refreshes immediately. The plugin leaves automatic installation to WordPress policy. Downloads use GitHub and its asset servers. Requests expose the server IP and updater client name, with no site URL, content, settings or credentials added by the updater. If unavailable, check outbound HTTPS and rate limits. Stop on a checksum mismatch. The digest comes from GitHub and is not an independent signature.

**Manual install.** Match the version on the [Releases page](https://github.com/bpvips/007SEOGEO/releases). Download the plugin ZIP and its checksum, then verify the file. Stop if the digest differs. In WordPress, choose **Plugins → Add New Plugin → Upload Plugin** and replace the existing installation in `local-search-seo`. Keep a single active copy. Confirm the version, reopen editors and regenerate previews.

**Verify.** Compare the same public URLs before and after the upgrade. Check redirects, title, description, canonical, robots, structured data and the active XML index. Check ownership, applied batch history and published Q&A. Confirm that unapproved sharing groups remain off. Treat uncertain cache freshness as a reason to investigate before more changes.

**Roll back.** Pause writes and capture the affected URLs. While the new version is available, reverse unwanted batches and review sharing approvals, verification tags, template rules and team visibility. Restore your previous files in the same directory. Replacing files leaves database changes in place.

When reverting to 1.9.6.1, allow compressed trend caches to expire if the old version cannot read them, then rescan. Before reverting to a version older than 1.9.5, review and disable incompatible 302, 307 and 410 rules. Preserve new orders and editorial work before restoring any database snapshot. Recheck the same URLs after rollback.

<a id="checksum"></a>

## 校验安装包 · Verify the installation ZIP

在下载目录运行与你的系统对应的命令。Run the command for your system in the download directory. Use both files from the same release.

**Windows PowerShell**

```powershell
$zip = '007SEOGEO-2.0.0.zip'
$expected = ((Get-Content -LiteralPath "$zip.sha256" -Raw).Trim() -split '\s+')[0]
$actual = (Get-FileHash -LiteralPath $zip -Algorithm SHA256).Hash
if ($actual -ne $expected) { throw 'Checksum mismatch' }
Write-Output 'Checksum OK'
```

**Linux**

```sh
sha256sum -c 007SEOGEO-2.0.0.zip.sha256
```

**macOS**

```sh
shasum -a 256 -c 007SEOGEO-2.0.0.zip.sha256
```

Published ZIP SHA-256

```text
49847b0302c66862dd2aef80fb9c01bf5cef5e6d347d1234aca8b53058733640
```

校验对象是上方发行附件，GitHub 自动生成的仓库源码包有不同的文件结构和摘要。This digest applies to the published plugin asset. GitHub's repository source archives have different contents and checksums.
