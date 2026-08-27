<?php
/**
 * @var array<string,mixed>            $invoice
 * @var Modules\Payments\PaymentIntent $intent
 */
$invoiceId = (int) $invoice['id'];
?>
<p class="small"><a href="<?= e(url('/client/invoices/' . $invoiceId)) ?>">&larr; Back to invoice</a></p>

<div class="card">
    <div class="card__head">
        <h2>Payment instructions</h2>
        <div class="grow"></div>
        <span class="badge badge--warning">Awaiting transfer</span>
    </div>
    <div class="card__body">
        <table class="kv mb-2">
            <tbody>
            <tr><th>Invoice</th><td><strong><?= e((string) $invoice['invoice_number']) ?></strong></td></tr>
            <tr><th>Amount due</th><td><strong><?= e(money((float) $invoice['balance'], (string) $invoice['currency'])) ?></strong></td></tr>
            <tr>
                <th>Please quote</th>
                <td>
                    <code><?= e((string) $invoice['invoice_number']) ?></code>
                    <button class="btn--link tiny" type="button" data-copy="<?= e((string) $invoice['invoice_number']) ?>">Copy</button>
                </td>
            </tr>
            </tbody>
        </table>

        <div class="alert alert--info">
            <?= nl2br(e($intent->message)) ?>
        </div>

        <p class="small muted">
            Once you have sent the transfer, let us know using the form on the invoice page so our billing team can match
            it up. Your services are not interrupted while we confirm the funds.
        </p>

        <a class="btn" href="<?= e(url('/client/invoices/' . $invoiceId)) ?>">Back to the invoice</a>
    </div>
</div>
