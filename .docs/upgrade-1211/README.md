# upgrade-1211 — upstream master（3.17.0 之后 18 个提交）合并记录

> 日期：2026-12-11
> 分支：`upgrade/1211`（基于 `dev-self-hosted` @ `8cefd8cfc`）
> 合并来源：`master` @ `f2d67fc1c`（v3.17.0 `e4763f16c` 之后的 18 个提交）
> 版本：appVersion **3.17.0** / dbVersion **3.5.37**（均未变化，无迁移）

---

## 1. 目标与原则

- 在独立分支完成合并与验证，验收通过后再快进合入 `dev-self-hosted`。
- 保留 fork 二开功能：
  - CostTracking 成本插件（5 个模板钩子 / 6 个插入点）
  - TeamDocs 帮助菜单文档插件
  - PostgreSQL 报表 / 工单修复
  - zh-CN 中文翻译
  - 生产部署工具链（`deploy/`）与 HTTPS 邮件传输
- 本次上游**未发版**：无 appVersion/dbVersion 变化、无迁移、无 composer 依赖变化。按用户决定采用日期式命名（`upgrade/1211`），**不新增 tag**，收尾把 `latest` 移到最终提交。

## 2. 环境

| 用途 | 方式 |
|---|---|
| 单元 / 验收测试 | `.dev/docker-compose.yaml` + `.dev/docker-compose.tests.yaml`（PHP 8.4.28 Apache、MySQL 8.4、Selenium Chromium、MailDev） |
| 静态检查 | 同一 `leantime-dev` 容器（PHP 8.4.28，含 GD / intl / pdo_mysql / pdo_pgsql） |
| 前端构建 | 宿主机 Node 24.21.0 / npm 11.19.0 |
| Docker | 29.9.3（Windows 11，仓库通过绑定挂载进容器） |
| 远端 | SSH 不可用（publickey denied）；fetch/push 走 HTTPS + `gh` 凭据，未修改 remote 配置 |

> 宿主机无 PHP / Composer / make，所有 PHP 命令均通过 `docker compose … exec leantime-dev` 执行。

## 3. P0 基线（`dev-self-hosted` @ `8cefd8cfc`）

| 项 | 结果 |
|---|---|
| 单元测试（3 分片，Codeception 5.3.2） | 分片 1：937 tests / 2589 assertions / **1 failure**；分片 2：937 / 2465 全绿；分片 3：936 / 2674 / 11 skipped 全绿。合计 **2810 tests / 7728 assertions / 11 skipped / 1 failure** |
| 基线唯一失败 | `HttpTransportTest::test_builds_the_resend_transport`：`.dev/test.env` 设置 `LEAN_EMAIL_USE_SMTP=true`，`HttpTransport::create()` 按设计返回 null。以 `-e LEAN_EMAIL_USE_SMTP=false` 复跑 `tests/Unit/app/Core/Mail` → **11 tests 全绿**。属测试环境既存项，非本次合并引入 |
| PHPStan | **No errors（1193 文件）** |
| Pint | 5 个 fork 既存文件风格告警（`DatabaseHelper.php`、`MarkdownRenderer.php`、`TeamDocs/Hxcontrollers/Document.php`、`deploy/plugin_ensure.php`、`scripts/check-teamdocs-docs.php`），均非上游文件 |
| 前端构建 | `npm ci` + `npx mix` + `node generateBlocklist.mjs` 成功 |

> 3.17 记录中的 GD 缺失错误本次消失（dev 镜像含 GD），未复用旧数字。

## 4. P1 合并记录

```text
git switch -c upgrade/1211 dev-self-hosted
git merge --no-ff master -m "chore(upgrade): merge upstream master (f2d67fc1c) into fork"
```

- 合并提交：`1c60a5d3a`
- `git merge-tree --write-tree` 预判合并树：`b5a4007be`
- 机械预判与实测一致：**唯一内容冲突 `app/Language/zh-CN.ini`**（EOF 冲突块）；无目录/子模块冲突（本批次未改动 `app/Plugins`、`.gitmodules`、`deploy/`、`CLAUDE.md`）。
- 自动合并但已语义复核：`Tickets/Repositories/Tickets.php`、`Tickets/Templates/partials/ticketCard.blade.php`。
- 除 `zh-CN.ini` 外，合并树与预判树完全一致（`git diff --stat b5a4007be -- . ':(exclude)app/Language/zh-CN.ini'` 为空）。

## 5. P2 冲突解决

| 文件 | 解决 |
|---|---|
| `app/Language/zh-CN.ini` | 取 fork 版本（`git checkout --ours`，保留 3.17 人工翻译扩展），在 EOF 追加本批次新增的 20 个 key（19 个上游新增 + `oidc.error.disabled`），全部人工中文翻译 |

校验结果：

- 冲突标记：0
- `parse_ini_file(..., false)`：3867 keys；带 section 解析同样 3867 项（扁平、无 `[section]`）
- 相对 `en-US.ini` 缺失 key：**0**
- 重复 key：**0**

## 6. P3 自动合并语义复核

- fork 5 个钩子 / 6 个插入点全部保留：
  - `insideHelpMenu` — `headMenu.blade.php:155`
  - `projectCard.afterProgress` — `projectCard.blade.php:56`
  - `ticketCard.meta` — `ticketCard.blade.php:71`、`showKanban.blade.php:201`
  - `allTicketsTable.afterHeadCell` — `Tickets/showAll.blade.php:90`
  - `allTicketsTable.afterTitleCell` — `Tickets/showList.blade.php:85`
- `Tickets.php` 的 PostgreSQL 止血 `IN (NULL)` 4 处（244/247/250/253）保留；上游状态类型过滤重构（`applyStatusTypeFilter`，空集合 `whereRaw('1 = 0')`）已接受。
- `ticketCard.blade.php`：上游 `dtHelper()->isValidDateString(...)` 修复已接受，fork 钩子仍在卡片闭合前。
- CostTracking 依赖锚点仍在：`beforeEndRightColumn`（`submodules/ticketDetails.blade.php:258`）、`projectTabsList` / `projectTabsContent`（`showProject.blade.php:32/378`，位于新的 `<x-global::navigation.section-tabs>` 内）。
- TeamDocs 三份文档 SHA-256 与 `docs/` 源一致（`scripts/check-teamdocs-docs.php` 全部 in sync）。
- `makefile` 新增 `UNIT_SHARDS ?= 3` 与 `--shard` 循环；CI 的 `make unit-test` 自动继承。
- `config/sample.env` 的 `LEAN_EMAIL_SMTP_SECURE` 改为只接受小写 `tls` / `ssl`；fork 部署文档与 `.dev/test.env` 注释同步更新。

## 7. P4 构建与静态检查

| 项 | 结果 |
|---|---|
| `npx mix --production` | 成功（exit 0） |
| `node generateBlocklist.mjs` | 成功；生成的 `blocklist.json` / `public/dist/mix-manifest.json` 按惯例不提交（已还原） |
| PHPStan | **No errors（1193 文件）** |
| Pint | 5 个 fork 既存文件告警，无新增上游文件告警 |
| PHP 语法 | 119 个变更 PHP 文件 `php -l` 全部通过 |

## 8. P5 自动化测试（合并后）

### 单元测试（3 分片）

| 分片 | 结果 |
|---|---|
| 1 | 970 tests / 2646 assertions / **1 failure**（与基线同一个 `HttpTransportTest` 环境项） |
| 2 | 970 tests / 2658 assertions，全绿 |
| 3 | 970 tests / 2705 assertions / 11 skipped，全绿 |
| 合计 | **2910 tests / 8009 assertions / 11 skipped / 1 failure**（P0 基线 2810 / 7728 / 11 / 1） |

新增约 100 个用例（上游 Standup、ImportResult、SectionTabs、OidcConfig、EntityFormatter 等），**无新增失败**。

### Acceptance

环境说明：Windows 宿主 + Docker 绑定挂载使单请求耗时 10–30 秒，`.dev` 测试镜像默认开启 Xdebug（`mode=debug`、`start_with_request=yes`），会进一步拖慢每个请求。测试中的多数等待为默认 10 秒，因此超时类失败明显多于 3.12/3.17 记录（那两次的宿主性能/负载不同）。

| 轮次 | 结果 | 失败集合 |
|---|---|---|
| 1（xdebug 开） | 52 tests / 121 assertions / 14 skipped / 6 errors + 1 failure | `ApiCest:createAPIKey`、`BearerApiCest:nonManager...`、`TimesheetCest:changeTimezone/editTimesheet/showAllSaveWithHiddenColumn/showAllEditsTimesheet`、`deleteTimesheet` |
| 2（xdebug 开） | 52 / 147 / 14 skipped / 6 errors | `ApiCest:createAPIKey`、`SearchCest:...`、`TimesheetCest:editTimesheet/showAllSaveWithHiddenColumn/showAllEditsTimesheet/deleteTimesheet` |
| 3（xdebug off） | 52 / 149 / 14 skipped / 5 errors | `ApiCest:createAPIKey`、`TimesheetCest:editTimesheet/showAllSaveWithHiddenColumn/showAllEditsTimesheet/deleteTimesheet` |
| 诊断轮（xdebug off，临时把默认 10s 等待放宽到 120s） | 11 tests / 18 assertions / 2 errors | `TimesheetCest:logTimeOnTicketTimesheet`、`deleteTimesheet` |

三轮共同失败：`ApiCest:createAPIKey`、`TimesheetCest:editTimesheet/showAllSaveWithHiddenColumn/showAllEditsTimesheet/deleteTimesheet`；其中后两者是 3.12/3.17 已登记的慢环境基线项。失败产物显示服务端均返回 200、弹窗/API Key 已渲染、JSON-RPC 有响应，属等待超时而非 5xx/逻辑错误。

**诊断结论**：放宽默认等待后，`ApiCest:createAPIKey`、`editTimesheet`、`showAllSaveWithHiddenColumn`、`showAllEditsTimesheet` 全部通过；仅剩 `logTimeOnTicketTimesheet`（3.12 已登记慢环境抖动）与 `deleteTimesheet`（3.12/3.17 已登记基线）。**本次合并未引入 Acceptance 回归**，差异来自本机 I/O 慢导致的 10 秒默认等待超时。

> 临时放宽等待的测试文件与 `xdebug.mode=off` 仅用于诊断，不提交；验证后恢复。

## 9. P6 数据库

- 本批次**无迁移文件**，appVersion/dbVersion 不变（3.17.0 / 3.5.37）。
- MySQL 8.4（验收测试库 `leantime_test`，42 张表）：`php bin/leantime db:migrate` 连续执行两次均成功、无待执行迁移，`zp_settings.db-version = 3.5.37`（幂等 no-op）。
- PostgreSQL 16（QA 实例）：安装后核对 `db-version = 3.5.37`，`db:migrate` 复跑无操作（待补）。
- 生产库无需 `/install/update` 或迁移；部署前仍建议 `php bin/leantime db:backup`。

## 10. P7 浏览器 / HTML QA

实例：合并代码 + PostgreSQL 16 + TeamDocs / CostTracking 已启用；界面切换为 zh-CN；gstack 无头浏览器。为绕开 Windows 绑定挂载导致的 PHP 启动慢（CLI 启动约 25 秒），QA 实例把代码复制进容器本地磁盘。

| 检查项 | 结果 |
|---|---|
| 安装 / 登录 | `/install` 向导完成；`db-version = 3.5.37`；`db:migrate` 复跑无操作 |
| zh-CN | 界面完全中文；任务全表/项目/公司设置/个人资料均未出现 `label.*` / `text.*` 原始 key |
| TeamDocs 帮助菜单 | “团队文档 / 记账规矩 / Leantime 中文操作指南 / Leantime 中文术语表”四项；打开指南弹窗，Markdown 标题、TOC、正文正常渲染 |
| 新 section-tabs | 项目页 `项目详情/团队/模块/集成/待办事项设置/成本`；任务页 `工单详情/文件/时间跟踪/历史记录`；个人资料 `资料/安全/设置/通知/Webhook/主题/背景/PAT`；公司设置 `详情/API密钥/...`；均为 ARIA tablist 且可切换 |
| CostTracking 表单 | 任务弹窗内 `costtracking_cost` / `costtracking_actual_cost` 存在；保存后 `zp_ticket_costs` 写入（ticketId=8, cost=1111.11） |
| CostTracking 列表 | 任务全表 `预算成本` / `实际成本` 两列，16 个成本单元格 |
| CostTracking 看板 | `.ct-badge` 显示 `1,111.11` / `800.00`（`Format::number()` 正常工作，无 intl） |
| CostTracking 项目页 | 新 section-tabs 下「成本」tab 位于 `#costtracking`，显示项目成本汇总、预算成本、实际成本、项目预算、预算剩余、含成本任务数 |
| forms.field | 任务详情、时间表、项目/公司设置、个人资料页面渲染正常，无布局错乱 |
| 表情建议设置 | 公司设置页出现「表情建议」开关，`editorSettings.emojiSuggestions` 传入前端 |
| 工时页 | `/timesheets/showMy` 工时输入、`/timesheets/showAll` DataTables 正常 |
| JSON-RPC（Standup） | `leantime.rpc.tickets.standup.getStandup` 返回 `period.timezone=America/Los_Angeles`、`comingUp` 任务；`getProjectUpdates` 返回空数组 |
| `/mcp` | 未启用上游 McpServer 插件（fork 未打包），返回 “Can't find a valid controller for Mcp/Index”，与既有部署一致；底层服务已通过 JSON-RPC 验证 |
| 控制台错误 | 仅修复前的 00:15:52 缓存权限 500（见下），修复后无新错误 |

> 首次登录的 “Welcome to Leantime” 引导弹窗会在未完成引导时出现，属上游行为，不影响 QA 结论。

## 11. P8 文档与中文

- 本文件。
- `CLAUDE.md`：补充 section-tabs / forms.field、CompanyPagesFilter、OidcConfigFilter、MCP Standup、CSV 导入重写、`UNIT_SHARDS`、版本与最近合并点。
- `docs/leantime-zh-guide.md` 与 TeamDocs 打包副本保持 SHA-256 一致。
- zh-CN 新增 20 个 key（见 §5）。

## 12. 观察项 / 遗留

- **本机 Acceptance 环境偏慢**：Windows 宿主 + Docker 绑定挂载下 PHP CLI 启动约 25 秒、动态请求 10–60 秒；`.dev` 测试镜像默认 Xdebug `mode=debug`、`start_with_request=yes`。测试内默认 10 秒等待因此大量超时，诊断轮放宽等待后确认无合并回归（见 §8）。建议后续在验收时临时 `xdebug.mode=off` 或把代码放入容器本地磁盘。
- **QA 实例缓存权限**：把仓库 copy 进容器后，`storage/framework/cache` 内由 root 创建的缓存目录需 `chown -R www-data:www-data storage`，否则会 500（`file_put_contents … Permission denied`）。生产镜像的 entrypoint 已处理目录归属，不受影响。
- `HttpTransportTest` 依赖 `.dev/test.env` 的 `LEAN_EMAIL_USE_SMTP=true`，属既存测试环境问题（建议后续在测试内显式构造 `useSMTP=false`）。
- Pint 的 5 个 fork 文件风格告警为既存项。
- `latest` 标签移动后，因 appVersion 未变，构建产物文件名不变；部署需主动失效浏览器/CDN 缓存。

## 13. 回滚

- 代码：`git revert -m 1 1c60a5d3a` 或重置到 `8cefd8cfc`。
- 数据库：本次无 schema/数据变更，无需回滚。
- 生产：重新部署上一镜像。

## 14. 最终状态

- `upgrade/1211`：合并提交 `1c60a5d3a` + 文档提交 `9d25bead5`，已推送 origin。
- `dev-self-hosted`：快进合并 `upgrade/1211`（`8cefd8cfc` → `9d25bead5`），随后追加文档收尾提交 `0f4e80b10`，均已推送 origin。
- `latest` 标签：从 `2d88ba812` 移动到 `0f4e80b10`；未新增 fork tag（按用户决定）。
- 数据库：无迁移、版本保持 3.5.37；生产库无需 `/install/update`，部署前建议 `db:backup`。
- 部署提醒：appVersion 未变，构建产物文件名不变，部署后需主动失效浏览器/CDN 缓存。
