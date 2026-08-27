-- ============================================================================
-- HostFlow - baseline data.
--
-- Loaded by the installer after schema.sql. Uses INSERT IGNORE / ON DUPLICATE
-- KEY UPDATE so it is safe to re-run after an upgrade without clobbering
-- values an administrator has already changed.
--
-- The super administrator account is NOT created here: the installer inserts it
-- with a password_hash() generated at install time.
-- ============================================================================

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------------
-- Roles
-- ---------------------------------------------------------------------------
INSERT INTO `roles` (`name`, `slug`, `description`, `is_system`) VALUES
  ('Super Administrator', 'super-admin', 'Unrestricted access to every module and setting.', 1),
  ('Billing Staff',       'billing',     'Manages orders, invoices, payments and customers.', 0),
  ('Support Staff',       'support',     'Answers tickets and views customer services.', 0),
  ('Operations Staff',    'operations',  'Manages servers, services and provisioning.', 0)
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`);

-- ---------------------------------------------------------------------------
-- Permissions
-- ---------------------------------------------------------------------------
INSERT INTO `permissions` (`name`, `group_name`, `description`) VALUES
  ('customers.view',     'Customers',    'View customer profiles and history'),
  ('customers.edit',     'Customers',    'Create, edit, suspend and activate customers'),
  ('orders.view',        'Orders',       'View orders'),
  ('orders.manage',      'Orders',       'Change order status, cancel and accept orders'),
  ('invoices.view',      'Invoices',     'View invoices'),
  ('invoices.manage',    'Invoices',     'Create, edit, cancel invoices and record payments'),
  ('payments.view',      'Payments',     'View payments and transactions'),
  ('payments.manage',    'Payments',     'Record payments and issue refunds'),
  ('services.view',      'Services',     'View hosting services'),
  ('services.manage',    'Services',     'Suspend, unsuspend, terminate and edit services'),
  ('servers.view',       'Servers',      'View CyberPanel servers'),
  ('servers.manage',     'Servers',      'Add, edit and test CyberPanel servers'),
  ('products.view',      'Products',     'View hosting products'),
  ('products.manage',    'Products',     'Create and edit products, pricing and packages'),
  ('coupons.manage',     'Marketing',    'Create and edit coupons'),
  ('taxes.manage',       'Billing Setup','Create and edit tax rules'),
  ('domains.view',       'Domains',      'View domains'),
  ('domains.manage',     'Domains',      'Create and edit domains'),
  ('tickets.view',       'Support',      'View support tickets'),
  ('tickets.reply',      'Support',      'Reply to, assign and close tickets'),
  ('provisioning.manage','Automation',   'Retry, cancel and inspect provisioning jobs'),
  ('reports.view',       'Reporting',    'View and export reports'),
  ('logs.view',          'Reporting',    'View audit, API and webhook logs'),
  ('emails.manage',      'Configuration','Edit email templates and inspect the mail queue'),
  ('settings.manage',    'Configuration','Change application settings and gateway credentials'),
  ('staff.manage',       'Configuration','Manage staff accounts, roles and permissions'),
  ('backups.manage',     'Configuration','Create, download and delete database backups')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`);

-- Super admin holds every permission explicitly as well as the implicit
-- wildcard in Auth::permissions(), so the UI can render its checkbox matrix.
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id FROM `roles` r CROSS JOIN `permissions` p WHERE r.slug = 'super-admin';

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id FROM `roles` r JOIN `permissions` p
  ON p.name IN ('customers.view','customers.edit','orders.view','orders.manage','invoices.view',
                'invoices.manage','payments.view','payments.manage','services.view','reports.view',
                'products.view','tickets.view','tickets.reply','domains.view')
WHERE r.slug = 'billing';

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id FROM `roles` r JOIN `permissions` p
  ON p.name IN ('customers.view','tickets.view','tickets.reply','services.view','invoices.view',
                'orders.view','domains.view')
WHERE r.slug = 'support';

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id FROM `roles` r JOIN `permissions` p
  ON p.name IN ('servers.view','servers.manage','services.view','services.manage','provisioning.manage',
                'products.view','customers.view','tickets.view','logs.view')
WHERE r.slug = 'operations';

-- ---------------------------------------------------------------------------
-- Support departments
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO `ticket_departments` (`name`, `email`, `is_public`, `sort_order`) VALUES
  ('Technical Support', NULL, 1, 1),
  ('Billing',           NULL, 1, 2),
  ('Sales',             NULL, 1, 3),
  ('Abuse',             NULL, 0, 4);

-- ---------------------------------------------------------------------------
-- Product catalogue starter category
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO `product_categories` (`name`, `slug`, `description`, `status`, `sort_order`) VALUES
  ('Shared Hosting', 'shared-hosting', 'OpenLiteSpeed powered shared hosting on CyberPanel.', 'active', 1),
  ('Business Hosting', 'business-hosting', 'Higher resource plans for growing sites.', 'active', 2);

-- ---------------------------------------------------------------------------
-- Settings
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO `settings` (`group_name`, `setting_key`, `setting_value`, `value_type`, `is_encrypted`, `is_public`, `label`, `description`) VALUES
  -- Branding -------------------------------------------------------------
  ('branding','branding.site_name','HostFlow','string',0,1,'Site name','Shown in the browser title, emails and invoices.'),
  ('branding','branding.company_name','HostFlow Hosting','string',0,1,'Company legal name','Printed on invoices.'),
  ('branding','branding.company_address','','text',0,1,'Company address','Printed on invoices.'),
  ('branding','branding.company_tax_id','','string',0,1,'Company tax / GST number','Printed on invoices when set.'),
  ('branding','branding.support_email','support@example.com','string',0,1,'Support email',''),
  ('branding','branding.support_phone','','string',0,1,'Support phone',''),
  ('branding','branding.logo','','string',0,1,'Logo URL','Absolute or /public/assets path.'),
  ('branding','branding.favicon','','string',0,1,'Favicon URL',''),
  ('branding','branding.social_image','','string',0,1,'Social preview image','Used for og:image.'),
  ('branding','branding.meta_title','Fast, managed hosting powered by CyberPanel','string',0,1,'Default meta title',''),
  ('branding','branding.meta_description','Reliable OpenLiteSpeed hosting with instant setup, free SSL and 24/7 support.','text',0,1,'Default meta description',''),
  ('branding','branding.footer_text','','text',0,1,'Footer text',''),

  -- General --------------------------------------------------------------
  ('general','general.display_timezone','UTC','string',0,1,'Display timezone','Storage is always UTC.'),
  ('general','general.records_per_page','20','integer',0,0,'Records per page','Default page size for admin lists.'),
  ('general','general.registration_enabled','1','boolean',0,0,'Allow customer self-registration',''),
  ('general','general.terms_required','1','boolean',0,0,'Require terms acceptance at signup',''),
  ('general','general.client_panel_notice','','text',0,1,'Client dashboard notice','Optional banner shown to every customer.'),

  -- Legal pages ----------------------------------------------------------
  ('pages','pages.terms','','text',0,1,'Terms of Service','HTML shown on /terms.'),
  ('pages','pages.privacy','','text',0,1,'Privacy Policy','HTML shown on /privacy.'),
  ('pages','pages.refund','','text',0,1,'Refund Policy','HTML shown on /refund-policy.'),
  ('pages','pages.about','','text',0,1,'About page','HTML shown on /about.'),

  -- Billing --------------------------------------------------------------
  ('billing','billing.currency','INR','string',0,1,'Currency','ISO 4217 code.'),
  ('billing','billing.invoice_prefix','INV-','string',0,0,'Invoice number prefix',''),
  ('billing','billing.invoice_next_number','1000','integer',0,0,'Next invoice number','Sequential, incremented atomically.'),
  ('billing','billing.invoice_number_padding','5','integer',0,0,'Invoice number padding','Zero padding width.'),
  ('billing','billing.order_prefix','ORD-','string',0,0,'Order number prefix',''),
  ('billing','billing.ticket_prefix','TKT-','string',0,0,'Ticket number prefix',''),
  ('billing','billing.invoice_due_days','7','integer',0,0,'Invoice due days','Days from issue to due date.'),
  ('billing','billing.default_cycle','monthly','string',0,0,'Default billing cycle',''),
  ('billing','billing.allow_partial_payments','0','boolean',0,0,'Allow partial payments',''),
  ('billing','billing.invoice_notes','Thank you for your business.','text',0,0,'Default invoice note',''),
  ('billing','billing.late_fee_enabled','0','boolean',0,0,'Charge a late fee on overdue invoices',''),
  ('billing','billing.late_fee_amount','0.00','decimal',0,0,'Late fee amount',''),

  -- Tax ------------------------------------------------------------------
  ('tax','tax.enabled','1','boolean',0,0,'Enable tax calculation',''),
  ('tax','tax.default_country','IN','string',0,0,'Default tax country','Used when the customer has no address on file.'),
  ('tax','tax.compound','0','boolean',0,0,'Compound taxes',''),

  -- Automation -----------------------------------------------------------
  ('automation','automation.renewal_invoice_days','10','integer',0,0,'Generate renewal invoice N days before due',''),
  ('automation','automation.reminder_days','7,3,1','string',0,0,'Reminder schedule','Comma separated days before the due date.'),
  ('automation','automation.overdue_days','1','integer',0,0,'Mark overdue after N days past due',''),
  ('automation','automation.grace_period_days','0','integer',0,0,'Grace period days','Added before suspension counting starts.'),
  ('automation','automation.suspend_days','5','integer',0,0,'Suspend service N days past due',''),
  ('automation','automation.terminate_days','15','integer',0,0,'Terminate service N days past due',''),
  ('automation','automation.auto_suspend','1','boolean',0,0,'Enable automatic suspension',''),
  ('automation','automation.auto_terminate','0','boolean',0,0,'Enable automatic termination','Off by default: termination destroys hosting data.'),
  ('automation','automation.auto_unsuspend_on_payment','1','boolean',0,0,'Unsuspend automatically when an overdue invoice is paid',''),
  ('automation','automation.expiry_notice_days','7','integer',0,0,'Notify customers N days before service expiry',''),
  ('automation','automation.email_batch_size','25','integer',0,0,'Emails sent per queue run',''),
  ('automation','automation.provisioning_batch_size','10','integer',0,0,'Provisioning jobs per worker run',''),
  ('automation','automation.log_retention_days','120','integer',0,0,'Delete API/webhook logs older than N days',''),

  -- Provisioning ---------------------------------------------------------
  ('provisioning','provisioning.enabled','1','boolean',0,0,'Enable automatic provisioning',''),
  ('provisioning','provisioning.max_retries','5','integer',0,0,'Maximum provisioning attempts',''),
  ('provisioning','provisioning.retry_backoff_seconds','300','integer',0,0,'Base retry delay','Multiplied by the attempt number.'),
  ('provisioning','provisioning.issue_ssl','1','boolean',0,0,'Attempt free SSL issuance after creation',''),
  ('provisioning','provisioning.create_database','0','boolean',0,0,'Create a starter MySQL database',''),
  ('provisioning','provisioning.username_prefix','','string',0,0,'Hosting username prefix','Optional, e.g. hf.'),
  ('provisioning','provisioning.notify_admin_on_failure','1','boolean',0,0,'Email the admin when provisioning fails',''),
  ('provisioning','provisioning.suspend_on_terminate_fallback','1','boolean',0,0,'Suspend instead of terminate if termination fails',''),

  -- CyberPanel -----------------------------------------------------------
  ('cyberpanel','cyberpanel.api_timeout','45','integer',0,0,'API timeout (seconds)',''),
  ('cyberpanel','cyberpanel.api_retries','2','integer',0,0,'API retries for safe (idempotent) calls',''),
  ('cyberpanel','cyberpanel.verify_ssl','0','boolean',0,0,'Verify the CyberPanel TLS certificate','CyberPanel ships a self-signed certificate on :8090 by default.'),
  ('cyberpanel','cyberpanel.default_php','PHP 8.2','string',0,0,'Default PHP selection','Must match a PHP version installed on the server.'),
  ('cyberpanel','cyberpanel.default_acl','user','string',0,0,'ACL applied to created website owners',''),
  ('cyberpanel','cyberpanel.websites_limit','1','integer',0,0,'Websites limit for created owners',''),
  ('cyberpanel','cyberpanel.rest_path','/api','string',0,0,'REST API path prefix','CyberPanel legacy API mount point.'),
  ('cyberpanel','cyberpanel.cloud_path','/cloudAPI/','string',0,0,'Cloud API path','Controller based API mount point.'),
  ('cyberpanel','cyberpanel.endpoints','','json',0,0,'Endpoint overrides','JSON map of action => path, for CyberPanel builds that differ.'),

  -- SMTP / email ---------------------------------------------------------
  ('smtp','smtp.mailer','smtp','string',0,0,'Mail transport','smtp or mail (PHP mail()).'),
  ('smtp','smtp.host','','string',0,0,'SMTP host',''),
  ('smtp','smtp.port','587','integer',0,0,'SMTP port',''),
  ('smtp','smtp.username','','string',0,0,'SMTP username',''),
  ('smtp','smtp.password','','string',1,0,'SMTP password','Stored encrypted.'),
  ('smtp','smtp.encryption','tls','string',0,0,'Encryption','tls, ssl or none.'),
  ('smtp','smtp.from_email','no-reply@example.com','string',0,0,'From email',''),
  ('smtp','smtp.from_name','HostFlow','string',0,0,'From name',''),
  ('smtp','smtp.timeout','20','integer',0,0,'SMTP timeout (seconds)',''),
  ('email','email.queue_enabled','1','boolean',0,0,'Queue outbound email','Recommended: keeps checkout fast.'),
  ('email','email.admin_notify_to','','string',0,0,'Admin notification address','Defaults to the support email.'),
  ('email','email.bcc','','string',0,0,'BCC all outbound mail',''),

  -- Payments -------------------------------------------------------------
  ('payment','payment.default_gateway','manual','string',0,0,'Default gateway',''),
  ('payment','payment.manual.enabled','1','boolean',0,1,'Enable manual / bank transfer',''),
  ('payment','payment.manual.label','Bank Transfer','string',0,1,'Manual method label',''),
  ('payment','payment.manual.instructions','Transfer the invoice total to the bank account shown on your invoice and reply with the reference number.','text',0,1,'Manual payment instructions',''),
  ('payment','payment.payu.enabled','0','boolean',0,0,'Enable PayU',''),
  ('payment','payment.payu.mode','test','string',0,0,'PayU mode','test or live.'),
  ('payment','payment.payu.merchant_key','','string',0,0,'PayU merchant key',''),
  ('payment','payment.payu.merchant_salt','','string',1,0,'PayU merchant salt','Stored encrypted; used for hash verification.'),
  ('payment','payment.razorpay.enabled','0','boolean',0,0,'Enable Razorpay',''),
  ('payment','payment.razorpay.key_id','','string',0,0,'Razorpay key id',''),
  ('payment','payment.razorpay.key_secret','','string',1,0,'Razorpay key secret','Stored encrypted.'),
  ('payment','payment.razorpay.webhook_secret','','string',1,0,'Razorpay webhook secret','Stored encrypted.'),
  ('payment','payment.cashfree.enabled','0','boolean',0,0,'Enable Cashfree',''),
  ('payment','payment.cashfree.mode','test','string',0,0,'Cashfree mode','test or live.'),
  ('payment','payment.cashfree.app_id','','string',0,0,'Cashfree app id',''),
  ('payment','payment.cashfree.secret_key','','string',1,0,'Cashfree secret key','Stored encrypted.'),
  ('payment','payment.cashfree.webhook_secret','','string',1,0,'Cashfree webhook secret','Stored encrypted; falls back to the secret key.'),

  -- Security -------------------------------------------------------------
  ('security','security.require_email_verification','1','boolean',0,0,'Require email verification',''),
  ('security','security.max_login_attempts','5','integer',0,0,'Max login attempts before lockout',''),
  ('security','security.lockout_minutes','15','integer',0,0,'Lockout duration (minutes)',''),
  ('security','security.reset_token_minutes','60','integer',0,0,'Password reset link validity (minutes)',''),
  ('security','security.verify_token_hours','48','integer',0,0,'Email verification link validity (hours)',''),
  ('security','security.max_upload_mb','5','integer',0,0,'Maximum attachment size (MB)',''),
  ('security','security.allowed_upload_ext','png,jpg,jpeg,gif,pdf,txt,log,zip','string',0,0,'Allowed attachment extensions',''),

  -- Support --------------------------------------------------------------
  ('support','support.attachments_enabled','1','boolean',0,1,'Allow ticket attachments',''),
  ('support','support.max_attachments','3','integer',0,1,'Attachments per message',''),
  ('support','support.auto_close_days','7','integer',0,0,'Auto-close answered tickets after N days','0 disables.'),

  -- Notifications --------------------------------------------------------
  ('notifications','notifications.invoice_created','1','boolean',0,0,'Notify on new invoice',''),
  ('notifications','notifications.payment_received','1','boolean',0,0,'Notify on payment received',''),
  ('notifications','notifications.service_activated','1','boolean',0,0,'Notify on service activation',''),
  ('notifications','notifications.service_suspended','1','boolean',0,0,'Notify on suspension',''),
  ('notifications','notifications.service_expiring','1','boolean',0,0,'Notify before expiry',''),
  ('notifications','notifications.ticket_reply','1','boolean',0,0,'Notify on ticket reply',''),

  -- Maintenance ----------------------------------------------------------
  ('maintenance','maintenance.enabled','0','boolean',0,0,'Maintenance mode',''),
  ('maintenance','maintenance.message','We are performing scheduled maintenance and will be back shortly.','text',0,1,'Maintenance message',''),
  ('maintenance','maintenance.bypass_key','','string',0,0,'Maintenance bypass key','Append ?bypass=KEY to reach the site while in maintenance.');

-- ---------------------------------------------------------------------------
-- Tax rule example (disabled until an administrator reviews it)
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO `tax_rules` (`name`, `rate`, `country`, `state`, `priority`, `inclusive`, `status`) VALUES
  ('GST 18%', 18.000, 'IN', NULL, 1, 0, 'inactive');
