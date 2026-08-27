<?php
/**
 * Gateway hand-off page.
 *
 * For MODE_REDIRECT_POST it renders a signed, auto-submitting form (PayU).
 * For MODE_CHECKOUT_JS it loads the provider's SDK and opens their checkout
 * (Razorpay, Cashfree). Either way, no amount is trusted from this page: the
 * gateway reports the outcome back to our verified return/webhook handlers.
 *
 * @var array<string,mixed>              $invoice
 * @var Modules\Payments\PaymentIntent   $intent
 * @var array<string,mixed>|null         $customer
 */

use Modules\Payments\PaymentIntent;

$invoiceUrl = url('/client/invoices/' . (int) $invoice['id']);
$returnUrl  = url('/client/invoices/' . (int) $invoice['id'] . '/return/' . $intent->gateway);
?>
<div class="auth__panel center">
    <div class="empty__icon" style="margin:0 auto 1rem">&#128179;</div>
    <h2 style="font-size:1.1rem">Taking you to the payment page</h2>
    <p class="small muted">
        Invoice <?= e((string) $invoice['invoice_number']) ?> &middot;
        <?= e(money((float) $invoice['balance'], (string) $invoice['currency'])) ?>
    </p>
    <div class="skeleton" style="height:8px;margin:1.25rem 0"></div>
    <p class="tiny muted">Do not close this window. If nothing happens within a few seconds, use the button below.</p>

    <?php if ($intent->mode === PaymentIntent::MODE_REDIRECT_POST): ?>
        <form method="post" action="<?= e($intent->url) ?>" data-autosubmit id="gateway-form">
            <?php foreach ($intent->fields as $name => $value): ?>
                <input type="hidden" name="<?= e((string) $name) ?>" value="<?= e((string) $value) ?>">
            <?php endforeach; ?>
            <button class="btn" type="submit">Continue to payment</button>
        </form>
    <?php elseif ($intent->mode === PaymentIntent::MODE_CHECKOUT_JS): ?>
        <button class="btn" type="button" id="open-checkout">Open payment window</button>

        <form method="get" action="<?= e($returnUrl) ?>" id="return-form">
            <?php if ($intent->gateway === 'cashfree'): ?>
                <input type="hidden" name="order_id" value="<?= e((string) ($intent->config['order_id'] ?? '')) ?>">
            <?php endif; ?>
            <input type="hidden" name="razorpay_payment_id" value="">
            <input type="hidden" name="razorpay_order_id" value="">
            <input type="hidden" name="razorpay_signature" value="">
        </form>

        <script src="<?= e($intent->scriptUrl) ?>"></script>
        <script>
            (function () {
                var gateway = <?= json_encode($intent->gateway) ?>;
                var config = <?= json_encode($intent->config, JSON_UNESCAPED_SLASHES) ?>;
                var invoiceUrl = <?= json_encode($invoiceUrl) ?>;
                var returnForm = document.getElementById('return-form');
                var button = document.getElementById('open-checkout');

                function fail(message) {
                    if (window.HostFlow && window.HostFlow.toast) {
                        window.HostFlow.toast(message, 'error', 9000);
                    }
                    window.setTimeout(function () { window.location.href = invoiceUrl; }, 2500);
                }

                function launch() {
                    if (gateway === 'razorpay') {
                        if (typeof window.Razorpay !== 'function') {
                            fail('The payment window could not load. Please try again or choose another method.');
                            return;
                        }
                        var checkout = new window.Razorpay({
                            key: config.key,
                            order_id: config.order_id,
                            amount: config.amount,
                            currency: config.currency,
                            name: config.name,
                            description: config.description,
                            prefill: config.prefill,
                            notes: config.notes,
                            theme: config.theme,
                            handler: function (response) {
                                // Hand the signed triplet to our server for verification.
                                returnForm.razorpay_payment_id.value = response.razorpay_payment_id || '';
                                returnForm.razorpay_order_id.value = response.razorpay_order_id || '';
                                returnForm.razorpay_signature.value = response.razorpay_signature || '';
                                returnForm.submit();
                            },
                            modal: {
                                ondismiss: function () { window.location.href = invoiceUrl; }
                            }
                        });
                        checkout.open();
                        return;
                    }

                    if (gateway === 'cashfree') {
                        if (typeof window.Cashfree !== 'function') {
                            fail('The payment window could not load. Please try again or choose another method.');
                            return;
                        }
                        var cashfree = window.Cashfree({ mode: config.mode });
                        cashfree.checkout({
                            paymentSessionId: config.payment_session_id,
                            redirectTarget: '_self'
                        });
                        return;
                    }

                    fail('This payment method is not available right now.');
                }

                if (button) { button.addEventListener('click', launch); }
                window.setTimeout(launch, 700);
            })();
        </script>
    <?php else: ?>
        <a class="btn" href="<?= e($intent->url !== '' ? $intent->url : $invoiceUrl) ?>">Continue</a>
    <?php endif; ?>

    <p class="tiny mt-2"><a href="<?= e($invoiceUrl) ?>">Cancel and go back to the invoice</a></p>
</div>
