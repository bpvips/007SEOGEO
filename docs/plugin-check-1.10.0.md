# 1.10.0 · WordPress Plugin Check

2026-12-26 · WordPress 7.1.4 · PHP 8.3.30 · WP-CLI 3.0.1 · [Plugin Check 2.2.0](https://wordpress.org/plugins/plugin-check/)

| 检查对象 | 模式 | 错误 | 警告 |
|---|---|---:|---:|
| 1.9.9.2 自托管版基线 | new | 4 | 571 |
| 1.10.0 目录包 | new | 0 | 0 |
| 1.10.0 目录包 | update | 0 | 0 |
| 1.10.0 GitHub 包 | new | 1 | 0 |
| 目录包去除逐行检查注释的独立诊断副本 | new | 1 | 233 |

两个发行文件均逐项核对安装目录。使用全部 36 个已注册的稳定检查项，包括 5 个运行时检查，不传 --ignore-codes、--exclude-checks、--ignore-warnings 或 --use-pcpignore。实验开关返回相同的清单。未接入 AI 服务。检查通过不代表目录人工审核、收录或安全认证。没有向 WordPress.org 提交。

GitHub 版唯一目录错误为 plugin_updater_detected。保留 Update URI 让已安装的自托管版本正常升级。[WordPress.org 指南第 8 条](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/#8-plugins-may-not-send-executable-code-via-third-party-systems)适用于目录包。目录版不携带 GitHub 更新代码，两版共用 local-search-seo 目录和文本域，不应同时安装。

## 例外与复核

目录包保留 133 处逐行 PHPCS 说明。去除这些说明后，另行复核的 234 条结果包括以下几类。例外说明仅限定在对应代码行，不会修改检查器。详见 [逐行依据](plugin-check-1.10.0.csv)。

- 195 条自建表查询、即时读写与结构创建提示。扫描游标、条件写入、事务锁和旧表迁移需直接访问数据库，不能把并发状态替换成缓存。
- 21 条元数据查询、分类和排除性能提示。包括对单条 meta_id 更新的误判，以及分页前必须先应用的收录排除条件。大站仍需实测查询成本。
- 13 条既有 API 钩子前缀提示，保留已发布的 LLQ 接口及主题、核心钩子。另有 2 条只读 GET 参数的 nonce 提示和 2 条动态占位符数量提示。
- 1 条 cURL 错误。请求实际通过 wp_safe_remote_get() 发送。[http_api_curl](https://developer.wordpress.org/reference/hooks/http_api_curl/) 仅配置 WordPress 已创建的句柄，以固定已验证的公网 IP，禁用自动跳转和自动解压。删除这段配置会削弱现有的本站请求边界。该例外应在目录人工审核时说明。

## 在独立站复现

在全新测试站分别安装和启用目标包及 Plugin Check。运行时准备会使用临时数据表。切换包前请在测试副本清空旧插件目录，防止残留更新模块。以下命令从 WordPress 根目录运行。CLI 的 plugin check 必须在全局参数之前，确保运行时检查提前初始化。

```sh
wp plugin list-checks --format=json
wp plugin check local-search-seo --require=./wp-content/plugins/plugin-check/cli.php --mode=new --format=json
wp plugin check local-search-seo --require=./wp-content/plugins/plugin-check/cli.php --mode=update --format=json
```

发布验收还从第一条命令提取所有 slug，使用 --checks 显式指定全部项目，以便在运行时检查未加载时立即失败。检查输出中的类型与规则编号，不能只依赖进程退出码。

## 安装包指纹

- GitHub · 007SEOGEO-1.10.0.zip · SHA-256 `82a9d380fb63adefebba7ce422e8a1c3fce91d19fc88db71f138b205766947bd`
- WordPress.org · local-search-seo.1.10.0.zip · SHA-256 `093fec2829e0a9d142bfbad519289a628584143c191289f1e89a726fa36a5022`

## 功能验证

独立 WordPress 6.8.3 / PHP 7.4.33 和 7.1.4 / PHP 8.3.30 站点各通过 90 项断言。覆盖作者链接、编辑权限与 nonce、审计及链接查询、GEO 草稿、批量写入和保留人工变更的撤回、301、404、旧表迁移及卸载策略。数据库使用独立 SQLite 副本。未验证真实 MySQL 并发行锁和生产负载。

The directory build passed new and update checks with the documented line-specific exceptions. Removing those annotations in a diagnostic copy yields one error and 233 warnings. The GitHub package intentionally retains a separate updater and is not the package to submit. Neither build has been approved by WordPress.org.
