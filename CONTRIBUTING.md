# Contributing to 007SEOGEO

Use a staging site and a minimal, non-customer example. Include WordPress, PHP, theme, editor and plugin versions, reproduction steps, expected and observed results, and tests run. Remove credentials, private URLs, customer content and personal data. Do not post sensitive reports in public issues.

Keep changes focused. Preserve compatibility with existing WordPress data, field ownership and the local-only default. Check capabilities, nonces, escaping, preview and recovery for write actions. Keep attribution and include the source and license of third-party contributions.

Run the [verification commands](README.md#verify-and-build) before opening a pull request. For front-end changes, compare anonymous HTML or sitemap XML before and after the change.

Before reporting an issue, see the [diagnostic checklist](docs/operations.md) and the [developer guide](docs/development.md). For a user-visible change, update the [English](docs/guide.md) and [Chinese](docs/guide.zh-CN.md) guides, [walkthrough](docs/tutorial.zh-CN.md) and affected screenshots and add a concise entry under **Unreleased** in the [changelog](CHANGELOG.md). Describe any new default, stored data, external request or recovery step.

## 中文贡献指南

提交前先查阅[运行记录与排障](docs/operations.zh-CN.md)及[开发者指南](docs/development.md)。面向站长的功能变更请同步更新中英文使用指南、[图解教程](docs/tutorial.zh-CN.md)及受影响的截图，并在[版本日志](CHANGELOG.md)的「尚未发布」下说明默认行为、数据影响和恢复方式。

## 复现和修改

- 报告问题时写明 WordPress、PHP、主题、构造器、SEO 插件和页面缓存的版本与状态，附最短复现步骤、预期结果、实测结果。公开提交前删去真实客户内容、域名、Cookie、密钥、个人资料和授权参数。涉及安全的问题请先私下联系维护者。
- 每次处理一个问题。先用通用站点复现，再改动受影响模块。不要引入特定品牌规则、远程依赖或自动改变输出分工。站点检查与公开复检只能保存检查证据。
- 写入需要后端权限、Nonce 和输入校验。批量写入需要预览、确认、过期保护及恢复机制。公开样本或用户输入按实际输出环境转义。不要将后台预览或缓存未核实的样本当作公开验证通过。
- 保留现有 GPL v3 许可和上游署名。第三方依赖需提供来源、许可和可审查源码。不要提交生产数据库、临时站或含有后台会话的截图。

## 本地检查

项目根目录需有 PHP、Node.js 和 Python 3。先运行 `python tests/verify.py` 和 `php tests/seo197-boundary.php`。脚本检查插件头、版本、上游署名、PHP 与 JS 语法及复检和站点地图探针。PHP 桩测试只能证明相应逻辑，不代替 WordPress 实测。

另运行 `php tests/seo197-boundary.php` 验证 CSV 边界。运行 `python tests/build-release.py local-search-seo-test.zip` 生成独立安装包。目标文件必须尚不存在。源码目录下只放运行文件。将 ZIP 安装到一次性 WordPress 站点，分别用管理员和低权限帐号验证操作，再匿名获取 HTML 和 Sitemap XML。检查日志、重复标签、旧配置保留、过期预览、人工改动保护及撤回。禁止用真实站点执行写入和压力测试。

## 集成与发布

本项目内部集成脚本使用 Windows 临时 WordPress、MySQL、PHP、浏览器与 HTTP 中继夹具，不是单独下载源码即可执行的跨平台工具。新增功能请附可独立复现的操作步骤。区分 PASS、FAIL、MANUAL、BLOCKED 和 NOT RUN。

发布前通过 WordPress 官方 Plugin Check 复核待发布包。自托管发行与 WordPress.org 上架分别验收。不要跳过失败项或为了消除静态提示而取消数据库锁、网络地址固定与 JSON 安全序列化。
