<?php

declare(strict_types=1);

namespace App\Controllers\Client;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Response;
use App\Repositories\UserRepository;
use App\Services\AuditLogger;
use App\Services\AuthService;

final class ProfileController extends Controller
{
    public function show(): Response
    {
        $userId = $this->requireCustomer();

        return $this->view('client/profile', [
            'layout'    => 'client',
            'metaTitle' => 'My profile',
            'profile'   => (new UserRepository())->findCustomerWithProfile($userId),
            'countries' => $this->countries(),
        ]);
    }

    public function update(): Response
    {
        $userId = $this->requireCustomer();

        $data = $this->validate([
            'first_name' => 'required|max:60',
            'last_name'  => 'required|max:60',
            'phone'      => 'required|phone',
            'company'    => 'max:150',
            'address1'   => 'required|max:190',
            'address2'   => 'max:190',
            'city'       => 'required|max:90',
            'state'      => 'required|max:90',
            'country'    => 'required|max:2',
            'postcode'   => 'required|max:20',
            'tax_id'     => 'max:60',
        ], ['address1' => 'Address', 'postcode' => 'ZIP / postal code', 'tax_id' => 'Tax ID']);

        if (!array_key_exists(strtoupper((string) $data['country']), $this->countries())) {
            return $this->error('Choose your country from the list.', '/client/profile');
        }

        $users = new UserRepository();

        // The email address is intentionally not editable here: changing it would
        // need re-verification, so it goes through support.
        $users->update($userId, [
            'first_name' => (string) $data['first_name'],
            'last_name'  => (string) $data['last_name'],
            'phone'      => (string) $data['phone'],
            'company'    => ($data['company'] ?? '') !== '' ? (string) $data['company'] : null,
        ]);

        $users->upsertProfile($userId, [
            'address1' => (string) $data['address1'],
            'address2' => ($data['address2'] ?? '') !== '' ? (string) $data['address2'] : null,
            'city'     => (string) $data['city'],
            'state'    => (string) $data['state'],
            'country'  => strtoupper((string) $data['country']),
            'postcode' => (string) $data['postcode'],
            'tax_id'   => ($data['tax_id'] ?? '') !== '' ? (string) $data['tax_id'] : null,
        ]);

        Auth::refresh();
        AuditLogger::log('profile.updated', 'account', 'Profile details updated', 'user', $userId, $userId);

        return $this->success('Your details have been saved.', '/client/profile');
    }

    public function changePassword(): Response
    {
        $userId = $this->requireCustomer();

        $data = $this->validate([
            'current_password'      => 'required|max:200',
            'password'              => 'required|password',
            'password_confirmation' => 'required|matches:password',
        ], [
            'current_password'      => 'Current password',
            'password_confirmation' => 'Password confirmation',
        ]);

        $result = (new AuthService())->changePassword(
            $userId,
            (string) $data['current_password'],
            (string) $data['password']
        );

        return $result['success']
            ? $this->success($result['message'], '/client/profile')
            : $this->error($result['message'], '/client/profile');
    }

    /**
     * @return array<string,string>
     */
    private function countries(): array
    {
        return [
            'IN' => 'India', 'US' => 'United States', 'GB' => 'United Kingdom', 'AE' => 'United Arab Emirates',
            'AU' => 'Australia', 'CA' => 'Canada', 'SG' => 'Singapore', 'DE' => 'Germany', 'FR' => 'France',
            'NL' => 'Netherlands', 'IE' => 'Ireland', 'NZ' => 'New Zealand', 'ZA' => 'South Africa',
            'NG' => 'Nigeria', 'KE' => 'Kenya', 'BD' => 'Bangladesh', 'PK' => 'Pakistan', 'LK' => 'Sri Lanka',
            'NP' => 'Nepal', 'MY' => 'Malaysia', 'ID' => 'Indonesia', 'PH' => 'Philippines', 'TH' => 'Thailand',
            'JP' => 'Japan', 'BR' => 'Brazil', 'MX' => 'Mexico', 'ES' => 'Spain', 'IT' => 'Italy',
            'SE' => 'Sweden', 'NO' => 'Norway', 'DK' => 'Denmark', 'FI' => 'Finland', 'PL' => 'Poland',
            'CH' => 'Switzerland', 'AT' => 'Austria', 'BE' => 'Belgium', 'PT' => 'Portugal', 'SA' => 'Saudi Arabia',
            'QA' => 'Qatar', 'KW' => 'Kuwait', 'OM' => 'Oman', 'BH' => 'Bahrain', 'TR' => 'Turkey',
        ];
    }
}
