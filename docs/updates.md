# 更新与回退 · Updates and rollback

[中文首页](../README.zh-CN.md) · [English home](../README.md) · [版本日志 / Changelog](../CHANGELOG.md)

适用版本 1.9.7 · Self-hosted WordPress release

| 文件 / File | 用途 / Use |
| --- | --- |
| [007SEOGEO-1.9.7.zip](https://github.com/2405474279/007SEOGEO/releases/download/v1.9.7/007SEOGEO-1.9.7.zip) | 可安装的插件包 · Installable WordPress plugin |
| [007SEOGEO-1.9.7.zip.sha256](https://github.com/2405474279/007SEOGEO/releases/download/v1.9.7/007SEOGEO-1.9.7.zip.sha256) | 校验文件 · Checksum file |
| [v1.9.7](https://github.com/2405474279/007SEOGEO/releases/tag/v1.9.7) | 发行说明与源码 · Release notes and source |

## 中文 · 先做一次可回退的升级

### 升级前

- 确认 WordPress 6.8+、PHP 7.4+。为公开复检准备 DOM、mbstring、cURL 和可从服务器访问的本站公开地址。
- 保留当前 **插件文件和完整数据库备份**。本站字段 CSV 和规则 JSON 只覆盖部分资料。旧版本早于首个 GitHub 发行版时尤其要保留原安装包。
- 记下当前版本、启用的 SEO 插件、字段分工、首页类型及卸载策略。记录首页、一篇文章、一张普通页面和一个商品或服务页的公开标签数量与内容。记录实际可用的 Sitemap 地址。
- 等待正在进行的批次结束。保留尚未提交的编辑，升级后重新打开编辑器和生成预览。优先在测试站演练。

### 执行升级

1. 到 [Releases](https://github.com/2405474279/007SEOGEO/releases) 对照目标版本。在 Assets 下载可安装 ZIP 和校验文件。当前通过 GitHub 手动分发。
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

**Before updating.** Verify WordPress 6.8+, PHP 7.4+, the required extensions and public connectivity. Keep the current plugin files and a full database backup. CSV and JSON exports cover only selected records. Keep your own old ZIP, particularly for versions predating the first GitHub release.

Record the homepage mode, active SEO components, field assignments, uninstall policy and working sitemap address. Capture the current public output of the homepage, an article, a page and a product or service. Finish active batches and preserve unsaved work. Rehearse on staging.

**Install.** Match the version on the [Releases page](https://github.com/2405474279/007SEOGEO/releases). Download the plugin ZIP and its checksum, then verify the file. Stop if the digest differs. In WordPress, choose **Plugins → Add New Plugin → Upload Plugin** and replace the existing installation in `local-search-seo`. Keep a single active copy. Confirm the version, reopen editors and regenerate previews.

**Verify.** Compare the same public URLs before and after the upgrade. Check redirects, title, description, canonical, robots, structured data and the active XML index. Check ownership, applied batch history and published Q&A. Confirm that unapproved sharing groups remain off. Treat uncertain cache freshness as a reason to investigate before more changes.

**Roll back.** Pause writes and capture the affected URLs. While the new version is available, reverse unwanted batches and review sharing approvals, verification tags, template rules and team visibility. Restore your previous files in the same directory. Replacing files leaves database changes in place.

When reverting to 1.9.6.1, allow compressed trend caches to expire if the old version cannot read them, then rescan. Before reverting to a version older than 1.9.5, review and disable incompatible 302, 307 and 410 rules. Preserve new orders and editorial work before restoring any database snapshot. Recheck the same URLs after rollback.

## 校验安装包 · Verify the installation ZIP

在下载目录运行与你的系统对应的命令。Run the command for your system in the download directory. Use both files from the same release.

**Windows PowerShell**

```powershell
$zip = '007SEOGEO-1.9.7.zip'
$expected = ((Get-Content -LiteralPath "$zip.sha256" -Raw).Trim() -split '\s+')[0]
$actual = (Get-FileHash -LiteralPath $zip -Algorithm SHA256).Hash
if ($actual -ne $expected) { throw 'Checksum mismatch' }
Write-Output 'Checksum OK'
```

**Linux**

```sh
sha256sum -c 007SEOGEO-1.9.7.zip.sha256
```

**macOS**

```sh
shasum -a 256 -c 007SEOGEO-1.9.7.zip.sha256
```

Published ZIP SHA-256

```text
2ff4ee306cc3809e7930d511368d05f5377cf80618c5746c9ef7da2d384a0efb
```

校验对象是上方发行附件，GitHub 自动生成的仓库源码包有不同的文件结构和摘要。This digest applies to the published plugin asset. GitHub's repository source archives have different contents and checksums.
