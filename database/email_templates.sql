-- ============================================================================
-- HostFlow - default email templates.
--
-- Bodies contain the inner HTML only; MailService wraps them in
-- templates/emails/layout.php so branding stays consistent and editable in one
-- place. Variables use {{snake_case}} and are replaced by MailService.
--
-- Re-running this file restores the shipped defaults for any template an
-- administrator has NOT customised (INSERT IGNORE keeps their edits).
-- ============================================================================

SET NAMES utf8mb4;

INSERT IGNORE INTO `email_templates` (`template_key`, `name`, `subject`, `type`, `available_vars`, `body`) VALUES
('welcome', 'Welcome', 'Welcome to {{brand_name}}', 'customer',
 '{{customer_name}},{{first_name}},{{brand_name}},{{client_area_url}},{{support_email}}',
 '<h2>Welcome aboard, {{first_name}}</h2>
<p>Your {{brand_name}} account is ready. From your client area you can order hosting, manage services, pay invoices and open support tickets.</p>
<p><a class="btn" href="{{client_area_url}}">Go to my client area</a></p>
<p class="muted">Questions? Reply to this email or write to {{support_email}}.</p>'),

('email_verification', 'Email verification', 'Confirm your email address', 'customer',
 '{{customer_name}},{{first_name}},{{brand_name}},{{action_url}},{{expires_in}}',
 '<h2>Confirm your email address</h2>
<p>Hi {{first_name}}, please confirm this address so we can activate your {{brand_name}} account and send you billing notices.</p>
<p><a class="btn" href="{{action_url}}">Verify my email</a></p>
<p class="muted">This link expires in {{expires_in}}. If you did not create an account you can ignore this email.</p>'),

('password_reset', 'Password reset', 'Reset your {{brand_name}} password', 'customer',
 '{{customer_name}},{{first_name}},{{brand_name}},{{action_url}},{{expires_in}},{{ip_address}}',
 '<h2>Reset your password</h2>
<p>Hi {{first_name}}, we received a request to reset the password for your {{brand_name}} account.</p>
<p><a class="btn" href="{{action_url}}">Choose a new password</a></p>
<p class="muted">This link expires in {{expires_in}} and can be used once. Request origin: {{ip_address}}. If this was not you, no action is needed - your password stays unchanged.</p>'),

('order_confirmation', 'Order confirmation', 'Order {{order_number}} received', 'customer',
 '{{customer_name}},{{order_number}},{{order_total}},{{invoice_number}},{{invoice_url}},{{brand_name}}',
 '<h2>Thanks for your order</h2>
<p>Hi {{customer_name}}, we have recorded order <strong>{{order_number}}</strong> for {{order_total}}.</p>
<p>Invoice <strong>{{invoice_number}}</strong> is ready to pay. Hosting is set up automatically as soon as the payment is confirmed by the gateway.</p>
<p><a class="btn" href="{{invoice_url}}">View and pay invoice</a></p>'),

('payment_confirmation', 'Payment received', 'Payment received for {{invoice_number}}', 'customer',
 '{{customer_name}},{{invoice_number}},{{amount}},{{payment_method}},{{transaction_id}},{{invoice_url}}',
 '<h2>Payment received</h2>
<p>Hi {{customer_name}}, we have received {{amount}} for invoice <strong>{{invoice_number}}</strong>.</p>
<table class="data">
  <tr><td>Payment method</td><td>{{payment_method}}</td></tr>
  <tr><td>Reference</td><td>{{transaction_id}}</td></tr>
</table>
<p>If this payment covers a new order, your hosting account is being created now and you will receive its details in a separate email.</p>
<p><a class="btn" href="{{invoice_url}}">View invoice</a></p>'),

('invoice_generated', 'Invoice generated', 'Invoice {{invoice_number}} for {{amount}}', 'customer',
 '{{customer_name}},{{invoice_number}},{{amount}},{{due_date}},{{invoice_url}},{{items_table}}',
 '<h2>New invoice</h2>
<p>Hi {{customer_name}}, invoice <strong>{{invoice_number}}</strong> for {{amount}} is due on <strong>{{due_date}}</strong>.</p>
{{items_table}}
<p><a class="btn" href="{{invoice_url}}">Pay invoice</a></p>'),

('invoice_reminder', 'Invoice reminder', 'Reminder: invoice {{invoice_number}} due {{due_date}}', 'customer',
 '{{customer_name}},{{invoice_number}},{{amount}},{{due_date}},{{days_until_due}},{{invoice_url}}',
 '<h2>Payment reminder</h2>
<p>Hi {{customer_name}}, invoice <strong>{{invoice_number}}</strong> for {{amount}} is due in {{days_until_due}} on <strong>{{due_date}}</strong>.</p>
<p>Paying before the due date keeps your services running without interruption.</p>
<p><a class="btn" href="{{invoice_url}}">Pay now</a></p>'),

('invoice_overdue', 'Invoice overdue', 'Overdue: invoice {{invoice_number}}', 'customer',
 '{{customer_name}},{{invoice_number}},{{amount}},{{due_date}},{{suspend_date}},{{invoice_url}}',
 '<h2>Invoice overdue</h2>
<p>Hi {{customer_name}}, invoice <strong>{{invoice_number}}</strong> for {{amount}} was due on {{due_date}} and is now overdue.</p>
<p>To avoid interruption, please settle it before {{suspend_date}}.</p>
<p><a class="btn" href="{{invoice_url}}">Pay invoice</a></p>'),

('service_activated', 'Service activated', 'Your hosting for {{service_domain}} is live', 'customer',
 '{{customer_name}},{{service_domain}},{{plan_name}},{{username}},{{panel_url}},{{nameservers}},{{service_url}},{{next_due_date}}',
 '<h2>Your hosting account is ready</h2>
<p>Hi {{customer_name}}, hosting for <strong>{{service_domain}}</strong> has been created on our platform.</p>
<table class="data">
  <tr><td>Plan</td><td>{{plan_name}}</td></tr>
  <tr><td>Domain</td><td>{{service_domain}}</td></tr>
  <tr><td>Control panel user</td><td>{{username}}</td></tr>
  <tr><td>Control panel</td><td>{{panel_url}}</td></tr>
  <tr><td>Nameservers</td><td>{{nameservers}}</td></tr>
  <tr><td>Next due date</td><td>{{next_due_date}}</td></tr>
</table>
<p>For security we do not email passwords. Open the service page in your client area to reveal the initial control panel password and change it after your first sign-in.</p>
<p><a class="btn" href="{{service_url}}">Open service details</a></p>
<p class="muted">Point your domain at the nameservers above (or the server IP) so the site resolves. SSL is issued automatically once DNS resolves to our server.</p>'),

('service_suspended', 'Service suspended', 'Service for {{service_domain}} suspended', 'customer',
 '{{customer_name}},{{service_domain}},{{reason}},{{invoice_url}},{{terminate_date}}',
 '<h2>Service suspended</h2>
<p>Hi {{customer_name}}, hosting for <strong>{{service_domain}}</strong> has been suspended.</p>
<p>Reason: {{reason}}</p>
<p>Your files and databases are intact. Clearing the outstanding balance restores the account automatically. If nothing is paid, the account is scheduled for termination on {{terminate_date}}.</p>
<p><a class="btn" href="{{invoice_url}}">Settle outstanding invoice</a></p>'),

('service_unsuspended', 'Service reactivated', 'Service for {{service_domain}} reactivated', 'customer',
 '{{customer_name}},{{service_domain}},{{service_url}}',
 '<h2>Service reactivated</h2>
<p>Hi {{customer_name}}, hosting for <strong>{{service_domain}}</strong> is active again. Thank you for the payment.</p>
<p><a class="btn" href="{{service_url}}">Open service details</a></p>'),

('service_terminated', 'Service terminated', 'Service for {{service_domain}} terminated', 'customer',
 '{{customer_name}},{{service_domain}},{{reason}},{{support_email}}',
 '<h2>Service terminated</h2>
<p>Hi {{customer_name}}, hosting for <strong>{{service_domain}}</strong> has been terminated and its resources released.</p>
<p>Reason: {{reason}}</p>
<p>If this was unexpected, contact {{support_email}} as soon as possible.</p>'),

('service_expiring', 'Service expiring', 'Your service for {{service_domain}} renews on {{next_due_date}}', 'customer',
 '{{customer_name}},{{service_domain}},{{next_due_date}},{{amount}},{{service_url}}',
 '<h2>Upcoming renewal</h2>
<p>Hi {{customer_name}}, hosting for <strong>{{service_domain}}</strong> renews on <strong>{{next_due_date}}</strong> at {{amount}}.</p>
<p>A renewal invoice is generated automatically before the due date.</p>
<p><a class="btn" href="{{service_url}}">Review service</a></p>'),

('ticket_created', 'Ticket created', '[{{ticket_number}}] {{ticket_subject}}', 'customer',
 '{{customer_name}},{{ticket_number}},{{ticket_subject}},{{department}},{{priority}},{{message}},{{ticket_url}}',
 '<h2>We received your ticket</h2>
<p>Hi {{customer_name}}, ticket <strong>{{ticket_number}}</strong> has been opened in {{department}} with {{priority}} priority.</p>
<blockquote>{{message}}</blockquote>
<p><a class="btn" href="{{ticket_url}}">View ticket</a></p>'),

('ticket_reply', 'Ticket reply', '[{{ticket_number}}] Re: {{ticket_subject}}', 'customer',
 '{{customer_name}},{{ticket_number}},{{ticket_subject}},{{author}},{{message}},{{ticket_url}}',
 '<h2>New reply to your ticket</h2>
<p>Hi {{customer_name}}, {{author}} replied to ticket <strong>{{ticket_number}}</strong>.</p>
<blockquote>{{message}}</blockquote>
<p><a class="btn" href="{{ticket_url}}">Read and reply</a></p>'),

('admin_new_order', 'Admin: new order', 'New order {{order_number}} from {{customer_name}}', 'admin',
 '{{order_number}},{{customer_name}},{{customer_email}},{{order_total}},{{admin_url}}',
 '<h2>New order placed</h2>
<p>{{customer_name}} ({{customer_email}}) placed order <strong>{{order_number}}</strong> for {{order_total}}.</p>
<p><a class="btn" href="{{admin_url}}">Open in admin</a></p>'),

('admin_provisioning_failed', 'Admin: provisioning failed', 'Provisioning failed for {{service_domain}}', 'admin',
 '{{service_domain}},{{customer_name}},{{server_name}},{{error}},{{attempts}},{{admin_url}}',
 '<h2>Provisioning failed</h2>
<p>Automatic provisioning for <strong>{{service_domain}}</strong> ({{customer_name}}) failed after {{attempts}} attempt(s) on server {{server_name}}.</p>
<p>Reported error:</p>
<blockquote>{{error}}</blockquote>
<p>The customer payment is unaffected. Retry the job from the admin panel once the cause is fixed.</p>
<p><a class="btn" href="{{admin_url}}">Open provisioning queue</a></p>'),

('admin_manual_payment', 'Admin: manual payment submitted', 'Manual payment submitted for {{invoice_number}}', 'admin',
 '{{invoice_number}},{{customer_name}},{{amount}},{{reference}},{{admin_url}}',
 '<h2>Manual payment awaiting confirmation</h2>
<p>{{customer_name}} reported a bank transfer of {{amount}} for invoice <strong>{{invoice_number}}</strong>.</p>
<table class="data"><tr><td>Reference supplied</td><td>{{reference}}</td></tr></table>
<p>Verify the funds, then record the payment against the invoice.</p>
<p><a class="btn" href="{{admin_url}}">Open invoice</a></p>');
