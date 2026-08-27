<?php
/**
 * Email wrapper. Inline styles and a table-free single column layout, which is
 * the most reliable combination across Gmail, Outlook and Apple Mail.
 *
 * @var string $subject
 * @var string $contentHtml
 * @var string $brandName
 * @var string $brandLogo
 * @var string $supportEmail
 * @var string $footerText
 * @var string $siteUrl
 */
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($subject) ?></title>
<style>
    body { margin:0; padding:0; background:#f1f5f9; font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif; color:#0f172a; }
    .wrap { max-width:600px; margin:0 auto; padding:24px 12px; }
    .card { background:#ffffff; border-radius:12px; overflow:hidden; border:1px solid #e2e8f0; }
    .head { padding:20px 26px; border-bottom:1px solid #f1f5f9; }
    .head .name { font-size:17px; font-weight:700; color:#312e81; text-decoration:none; }
    .body { padding:26px; font-size:15px; line-height:1.6; }
    .body h2 { margin:0 0 14px; font-size:19px; line-height:1.3; color:#0f172a; }
    .body p { margin:0 0 14px; }
    .body blockquote { margin:0 0 16px; padding:12px 14px; background:#f8fafc; border-left:3px solid #cbd5e1; color:#334155; font-size:14px; white-space:pre-wrap; }
    .btn { display:inline-block; background:#4f46e5; color:#ffffff !important; text-decoration:none; padding:11px 22px; border-radius:8px; font-weight:600; font-size:15px; }
    table.data { width:100%; border-collapse:collapse; margin:0 0 16px; font-size:14px; }
    table.data td { padding:8px 10px; border:1px solid #e2e8f0; }
    table.data td:first-child { background:#f8fafc; color:#64748b; width:42%; }
    .muted { color:#64748b; font-size:13px; }
    .foot { padding:18px 26px 24px; text-align:center; color:#94a3b8; font-size:12px; line-height:1.6; }
    .foot a { color:#64748b; }
    @media (max-width:520px) {
        .body, .head { padding:18px; }
        table.data td { display:block; width:100% !important; border-bottom:0; }
        table.data tr { display:block; border-bottom:1px solid #e2e8f0; }
    }
</style>
</head>
<body>
<div class="wrap">
    <div class="card">
        <div class="head">
            <?php if ($brandLogo !== ''): ?>
                <a href="<?= e($siteUrl) ?>"><img src="<?= e($brandLogo) ?>" alt="<?= e($brandName) ?>" style="max-height:34px;border:0"></a>
            <?php else: ?>
                <a class="name" href="<?= e($siteUrl) ?>"><?= e($brandName) ?></a>
            <?php endif; ?>
        </div>
        <div class="body">
            <?= $contentHtml ?>
        </div>
    </div>
    <div class="foot">
        <?php if ($footerText !== ''): ?>
            <div><?= e($footerText) ?></div>
        <?php endif; ?>
        <div>
            <?= e($brandName) ?>
            <?php if ($supportEmail !== ''): ?>
                &middot; <a href="mailto:<?= e($supportEmail) ?>"><?= e($supportEmail) ?></a>
            <?php endif; ?>
        </div>
        <div style="margin-top:6px">
            This is an automated message about your hosting account. Please do not share it - it may contain account details.
        </div>
    </div>
</div>
</body>
</html>
