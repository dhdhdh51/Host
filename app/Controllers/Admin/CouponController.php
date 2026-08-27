<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Response;
use App\Repositories\CouponRepository;
use App\Repositories\ProductRepository;
use App\Services\AuditLogger;

final class CouponController extends Controller
{
    public function index(): Response
    {
        $params  = $this->listParams();
        $coupons = new CouponRepository();

        return $this->view('admin/coupons/index', [
            'layout'    => 'admin',
            'metaTitle' => 'Coupons',
            'paginator' => $coupons->paginateAdmin(
                $params['page'],
                $params['perPage'],
                $params['search'],
                '/admin/coupons',
                ['q' => $params['search']]
            ),
            'search'    => $params['search'],
        ]);
    }

    public function create(): Response
    {
        return $this->view('admin/coupons/form', [
            'layout'      => 'admin',
            'metaTitle'   => 'New coupon',
            'coupon'      => null,
            'products'    => (new ProductRepository())->selectList(),
            'selected'    => [],
            'usages'      => [],
            'cycles'      => billing_cycles(),
            'selectedCycles' => [],
        ]);
    }

    public function edit(): Response
    {
        $id      = $this->request->routeInt('id');
        $coupons = new CouponRepository();
        $coupon  = $coupons->find($id);

        if ($coupon === null) {
            $this->notFound('That coupon could not be found.');
        }

        return $this->view('admin/coupons/form', [
            'layout'      => 'admin',
            'metaTitle'   => (string) $coupon['code'],
            'coupon'      => $coupon,
            'products'    => (new ProductRepository())->selectList(),
            'selected'    => $coupons->productIds($id),
            'usages'      => $coupons->usages($id, 25),
            'cycles'      => billing_cycles(),
            'selectedCycles' => array_filter(array_map('trim', explode(',', (string) ($coupon['applies_to_cycles'] ?? '')))),
        ]);
    }

    public function store(): Response
    {
        $data    = $this->couponInput(0);
        $coupons = new CouponRepository();

        $couponId = $coupons->create($this->couponRow($data));
        $coupons->syncProducts($couponId, array_map('intval', $this->request->stringList('product_ids')));

        AuditLogger::log(
            'coupon.created',
            'marketing',
            sprintf('Coupon %s created (%s)', (string) $data['code'], $this->describe($data)),
            'coupon',
            $couponId
        );

        return $this->success('Coupon created.', '/admin/coupons/' . $couponId);
    }

    public function update(): Response
    {
        $id      = $this->request->routeInt('id');
        $coupons = new CouponRepository();

        if ($coupons->find($id) === null) {
            $this->notFound('That coupon could not be found.');
        }

        $data = $this->couponInput($id);
        $coupons->update($id, $this->couponRow($data));
        $coupons->syncProducts($id, array_map('intval', $this->request->stringList('product_ids')));

        AuditLogger::log('coupon.updated', 'marketing', sprintf('Coupon %s updated', (string) $data['code']), 'coupon', $id);

        return $this->success('Coupon saved.', '/admin/coupons/' . $id);
    }

    public function destroy(): Response
    {
        $id      = $this->request->routeInt('id');
        $coupons = new CouponRepository();
        $coupon  = $coupons->find($id);

        if ($coupon === null) {
            $this->notFound('That coupon could not be found.');
        }

        // Redemption history is part of the audit trail, so a used coupon is
        // deactivated rather than deleted.
        if ((int) $coupon['used_count'] > 0) {
            $coupons->update($id, ['status' => 'inactive']);
            AuditLogger::log(
                'coupon.deactivated',
                'marketing',
                sprintf('Coupon %s deactivated (used %d time(s), history kept)', (string) $coupon['code'], (int) $coupon['used_count']),
                'coupon',
                $id
            );

            return $this->success(
                'This coupon has been redeemed before, so it was deactivated instead of deleted to preserve the history.',
                '/admin/coupons'
            );
        }

        $coupons->delete($id);
        AuditLogger::log('coupon.deleted', 'marketing', sprintf('Coupon %s deleted', (string) $coupon['code']), 'coupon', $id);

        return $this->success('Coupon deleted.', '/admin/coupons');
    }

    // -----------------------------------------------------------------------

    /**
     * @return array<string,mixed>
     */
    private function couponInput(int $ignoreId): array
    {
        $data = $this->validate([
            'code'             => 'required|max:60|alpha_dash',
            'description'      => 'max:255',
            'discount_type'    => 'required|in:percentage,fixed',
            'discount_value'   => 'required|decimal|min:0.01',
            'max_discount'     => 'decimal',
            'min_order_amount' => 'decimal',
            'starts_at'        => 'date',
            'expires_at'       => 'date',
            'usage_limit'      => 'integer|min:0',
            'per_user_limit'   => 'integer|min:0',
            'applies_to'       => 'required|in:all,selected',
            'status'           => 'required|in:active,inactive',
        ], ['code' => 'Coupon code']);

        $data['code'] = strtoupper((string) $data['code']);

        if ((new CouponRepository())->codeExists((string) $data['code'], $ignoreId)) {
            throw new \App\Core\Exceptions\ValidationException(['code' => 'That coupon code is already in use.']);
        }

        if ((string) $data['discount_type'] === 'percentage' && (float) $data['discount_value'] > 100) {
            throw new \App\Core\Exceptions\ValidationException(['discount_value' => 'A percentage discount cannot exceed 100.']);
        }

        if (($data['starts_at'] ?? '') !== '' && ($data['expires_at'] ?? '') !== ''
            && strtotime((string) $data['expires_at']) < strtotime((string) $data['starts_at'])) {
            throw new \App\Core\Exceptions\ValidationException(['expires_at' => 'The end date must be after the start date.']);
        }

        return $data;
    }

    /**
     * @param  array<string,mixed> $data
     * @return array<string,mixed>
     */
    private function couponRow(array $data): array
    {
        $cycles = array_values(array_filter(
            $this->request->stringList('cycles'),
            static fn (string $cycle): bool => array_key_exists($cycle, billing_cycles())
        ));

        return [
            'code'              => (string) $data['code'],
            'description'       => ($data['description'] ?? '') !== '' ? (string) $data['description'] : null,
            'discount_type'     => (string) $data['discount_type'],
            'discount_value'    => number_format(round((float) $data['discount_value'], 2), 2, '.', ''),
            'max_discount'      => ($data['max_discount'] ?? 0) > 0
                ? number_format(round((float) $data['max_discount'], 2), 2, '.', '')
                : null,
            'min_order_amount'  => number_format(round((float) ($data['min_order_amount'] ?? 0), 2), 2, '.', ''),
            'starts_at'         => ($data['starts_at'] ?? '') !== '' ? gmdate('Y-m-d H:i:s', strtotime((string) $data['starts_at']) ?: time()) : null,
            'expires_at'        => ($data['expires_at'] ?? '') !== '' ? gmdate('Y-m-d H:i:s', strtotime((string) $data['expires_at']) ?: time()) : null,
            'usage_limit'       => max(0, (int) ($data['usage_limit'] ?? 0)),
            'per_user_limit'    => max(0, (int) ($data['per_user_limit'] ?? 1)),
            'applies_to'        => (string) $data['applies_to'],
            'applies_to_cycles' => $cycles === [] ? null : implode(',', $cycles),
            'recurring'         => $this->request->bool('recurring') ? 1 : 0,
            'first_order_only'  => $this->request->bool('first_order_only') ? 1 : 0,
            'status'            => (string) $data['status'],
        ];
    }

    /**
     * @param array<string,mixed> $data
     */
    private function describe(array $data): string
    {
        return (string) $data['discount_type'] === 'percentage'
            ? $data['discount_value'] . '% off'
            : money((float) $data['discount_value']) . ' off';
    }
}
