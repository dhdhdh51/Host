<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Core\Controller;
use App\Core\Response;
use App\Services\AuthService;
use App\Services\SettingService;

final class RegisterController extends Controller
{
    public function show(): Response
    {
        if (!(bool) SettingService::get('general.registration_enabled', true)) {
            return $this->view('auth/registration-closed', [
                'layout'    => 'auth',
                'metaTitle' => 'Registration closed',
            ]);
        }

        return $this->view('auth/register', [
            'layout'         => 'auth',
            'wide'           => true,
            'metaTitle'      => 'Create your account',
            'countries'      => $this->countries(),
            'termsRequired'  => (bool) SettingService::get('general.terms_required', true),
        ]);
    }

    public function register(): Response
    {
        $termsRequired = (bool) SettingService::get('general.terms_required', true);

        $rules = [
            'first_name'            => 'required|max:60',
            'last_name'             => 'required|max:60',
            'email'                 => 'required|email|max:190',
            'phone'                 => 'required|phone',
            'password'              => 'required|password',
            'password_confirmation' => 'required|matches:password',
            'address1'              => 'required|max:190',
            'city'                  => 'required|max:90',
            'state'                 => 'required|max:90',
            'country'               => 'required|max:2',
            'postcode'              => 'required|max:20',
            'company'               => 'max:150',
        ];

        $labels = [
            'password_confirmation' => 'Password confirmation',
            'address1'              => 'Address',
            'postcode'              => 'ZIP / postal code',
        ];

        $data = $this->validate($rules, $labels);

        if ($termsRequired && !$this->request->bool('accept_terms')) {
            return $this->error('Please accept the terms of service to continue.', '/register');
        }

        if (!array_key_exists(strtoupper((string) $data['country']), $this->countries())) {
            return $this->error('Choose your country from the list.', '/register');
        }

        $result = (new AuthService())->register($data);

        if (!$result['success']) {
            return $this->error($result['message'], '/register');
        }

        return $this->success($result['message'], '/login');
    }

    /**
     * Short ISO 3166-1 list. Kept in code (not settings) because it is data, not
     * configuration, and an operator has no reason to edit it.
     *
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
