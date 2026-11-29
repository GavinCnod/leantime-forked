# HTTPS 邮件传输（Resend）设计记录

- 日期：2026-11-29
- 触发：生产告警「leantime-forked 生产发信失败」——容器日志反复出现
  `sendmail: can't connect to remote host (127.0.0.1): Connection refused` 与
  `production.ERROR: Could not instantiate mail function.`

## 问题

生产部署在 Railway **Hobby** 套餐。Railway 文档明确：出站 SMTP 只在 Pro 及以上套餐开放，
Hobby/Free/Trial 必须使用 HTTPS 邮件 API（[Outbound Networking](https://docs.railway.com/networking/outbound-networking)）。

Leantime 的 `Mailer` 只有两种传输：`php mail()`（`useSMTP=false`，默认）或 SMTP。
Hobby 上两者都不可用：

- `php mail()` → busybox sendmail → 容器内 `127.0.0.1:25` 无人监听 → 失败；
- SMTP → 平台网络层拦截 25/465/587。

因此没有任何环境变量组合能让现有代码在 Hobby 上发信。

## 决策

在 `Mailer` 内部替换**投递步骤**，不动调用点、不动正文模板、不动 hook：

- 新增 `app/Core/Mail/`：`HttpTransport`（工厂）、`PhpMailerHttpTransport`
  （`extends PHPMailer`，只覆盖 `protected mailSend()`）、`ResendProvider`、
  `MailMessage` / `MailAttachment` / `MailProvider` / `MailProviderException`。
- `app/Core/Mailer.php` 的构造函数只改一行：
  `$this->mailAgent = HttpTransport::create($config) ?? new PHPMailer(false);`
- 新变量在工厂里直接读进程环境，不进入 `DefaultConfig` / `Environment`，
  把上游合并冲突限制在上述一行。

未配置 `LEAN_EMAIL_HTTP_*` 时工厂返回 `null`，行为与上游完全一致；
`LEAN_EMAIL_USE_SMTP=true` 时 SMTP 优先，同样不会走 HTTP。

## 配置

```env
LEAN_EMAIL_HTTP_PROVIDER=resend
LEAN_EMAIL_HTTP_API_KEY=re_xxxxxxxx
LEAN_EMAIL_RETURN=noreply@your-verified-domain.com
LEAN_EMAIL_FROM_NAME=Leantime
# 可选
#LEAN_EMAIL_HTTP_ENDPOINT=
```

- 发件地址必须属于 Resend 已验证的域名（SPF/DKIM）。
- `LEAN_EMAIL_SMTP_PORT` 等 SMTP 变量不再需要，也应避免 `LEAN_EMAIL_USE_SMTP=true`。
- Railway 修改变量会自动重新部署。

## 失败语义

与 `php mail()` 失败时完全一致，调用方无需改动：

```
Resend 非 2xx / 网络异常
→ MailProviderException
→ PhpMailerHttpTransport::mailSend() 转成 PHPMailer\Exception（消息带 [mail:http] 前缀）
→ PHPMailer::send() 捕获（exceptions=false）→ 返回 false，ErrorInfo 带原因
→ Mailer::sendMail() 现有 Log::error(ErrorInfo) 记录
```

## 覆盖范围

所有实际发送入口（`EmailWorker` 摘要、找回密码、邀请、@提及、提醒、`email:testemail`）
都通过容器获取 `Mailer`，因此一处替换全部生效。插件没有邮件调用。

内嵌 logo 以 `cid:` 存在于 HTML；`PhpMailerHttpTransport` 把 PHPMailer 的
`inline` 附件映射为 provider 的 `content_id`，邮件中的 logo 不会丢。

## 验证

```bash
railway ssh --service <app>
php bin/leantime email:testemail --address=you@example.com
railway logs
```

`email:testemail` 无论成败都以 0 退出，必须看日志。单元测试：
`tests/Unit/app/Core/Mail/`（payload、内联附件、错误映射、工厂回退）。
2026-11-29 验证：11 个单测通过（36 个断言），`pint --test` 通过。

## 合并上游注意

- 冲突面：`app/Core/Mailer.php` 一行（带 `// fork:` 注释）+ `laravelConfig.php`
  两处 `debug_blacklist` 键；其余都是新文件/新目录。
- 上游若重写 `Mailer::__construct`，保留 `HttpTransport::create($config) ?? ...` 这一行即可；
  上游改正文模板、hook、`sendMail()` 都不影响本传输。
- 不新增 Composer 依赖（Guzzle 已是直接依赖）。

## 已知缺口（未在本改动中处理）

1. `EmailWorker` 在 `sendMail()` 失败时仍删除队列行并更新 `lastMessageDate`
   （`app/Domain/Queue/Workers/EmailWorker.php:131-136`，上游 TODO），失败摘要不会重试。
2. `Auth::sendPasswordReset` 忽略 `sendMail()` 返回值，失败仍提示"已发送"。

两项都是上游行为，是否需要在本 fork 修正另行评估。
