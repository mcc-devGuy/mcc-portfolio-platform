<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Minimal, non-customer reference catalogue for the initial German/EU launch.
 *
 * This is a current reference snapshot, not a complete historical legal,
 * currency or tax database. Update reference data through reviewed releases.
 */
class PlatformReferenceSeeder extends Seeder
{
    public function run()
    {
        $db = $this->db;
        $now = date('Y-m-d H:i:s');

        $locales = [
            ['code' => 'de', 'language_name' => 'German', 'native_name' => 'Deutsch', 'active' => true, 'created_at' => $now],
            ['code' => 'en', 'language_name' => 'English', 'native_name' => 'English', 'active' => true, 'created_at' => $now],
        ];
        foreach ($locales as $row) {
            $db->table('ref_locales')->ignore(true)->insert($row);
        }

        $currencies = [
            ['code' => 'EUR', 'name' => 'Euro', 'minor_unit' => 2, 'active' => true, 'created_at' => $now],
            ['code' => 'CZK', 'name' => 'Czech koruna', 'minor_unit' => 2, 'active' => true, 'created_at' => $now],
            ['code' => 'DKK', 'name' => 'Danish krone', 'minor_unit' => 2, 'active' => true, 'created_at' => $now],
            ['code' => 'HUF', 'name' => 'Hungarian forint', 'minor_unit' => 2, 'active' => true, 'created_at' => $now],
            ['code' => 'PLN', 'name' => 'Polish zloty', 'minor_unit' => 2, 'active' => true, 'created_at' => $now],
            ['code' => 'RON', 'name' => 'Romanian leu', 'minor_unit' => 2, 'active' => true, 'created_at' => $now],
            ['code' => 'SEK', 'name' => 'Swedish krona', 'minor_unit' => 2, 'active' => true, 'created_at' => $now],
        ];
        foreach ($currencies as $row) {
            $db->table('ref_currencies')->ignore(true)->insert($row);
        }

        $countries = [
            ['AT', 'AUT', 'Austria', true], ['BE', 'BEL', 'Belgium', true],
            ['BG', 'BGR', 'Bulgaria', true], ['HR', 'HRV', 'Croatia', true],
            ['CY', 'CYP', 'Cyprus', true], ['CZ', 'CZE', 'Czechia', false],
            ['DK', 'DNK', 'Denmark', false], ['EE', 'EST', 'Estonia', true],
            ['FI', 'FIN', 'Finland', true], ['FR', 'FRA', 'France', true],
            ['DE', 'DEU', 'Germany', true], ['GR', 'GRC', 'Greece', true],
            ['HU', 'HUN', 'Hungary', false], ['IE', 'IRL', 'Ireland', true],
            ['IT', 'ITA', 'Italy', true], ['LV', 'LVA', 'Latvia', true],
            ['LT', 'LTU', 'Lithuania', true], ['LU', 'LUX', 'Luxembourg', true],
            ['MT', 'MLT', 'Malta', true], ['NL', 'NLD', 'Netherlands', true],
            ['PL', 'POL', 'Poland', false], ['PT', 'PRT', 'Portugal', true],
            ['RO', 'ROU', 'Romania', false], ['SK', 'SVK', 'Slovakia', true],
            ['SI', 'SVN', 'Slovenia', true], ['ES', 'ESP', 'Spain', true],
            ['SE', 'SWE', 'Sweden', false],
        ];
        foreach ($countries as [$iso2, $iso3, $name, $euroArea]) {
            $db->table('ref_countries')->ignore(true)->insert([
                'iso2' => $iso2,
                'iso3' => $iso3,
                'name' => $name,
                'eu_member' => true,
                'euro_area_member' => $euroArea,
                'active' => true,
                'created_at' => $now,
            ]);
        }

        $countryIds = [];
        foreach ($db->table('ref_countries')->select('id, iso2')->get()->getResultArray() as $row) {
            $countryIds[$row['iso2']] = (int) $row['id'];
        }
        $currencyIds = [];
        foreach ($db->table('ref_currencies')->select('id, code')->get()->getResultArray() as $row) {
            $currencyIds[$row['code']] = (int) $row['id'];
        }

        $nonEuroCurrencies = [
            'CZ' => 'CZK', 'DK' => 'DKK', 'HU' => 'HUF',
            'PL' => 'PLN', 'RO' => 'RON', 'SE' => 'SEK',
        ];
        foreach ($countries as [$iso2]) {
            $currencyCode = $nonEuroCurrencies[$iso2] ?? 'EUR';
            $db->table('ref_country_currencies')->ignore(true)->insert([
                'country_id' => $countryIds[$iso2],
                'currency_id' => $currencyIds[$currencyCode],
                'valid_from' => '2026-01-01',
                'valid_until' => null,
                'is_primary' => true,
                'created_at' => $now,
            ]);
        }

        $jurisdictions = [
            ['code' => 'EU', 'name' => 'European Union', 'jurisdiction_type' => 'supranational', 'country_id' => null, 'active' => true, 'created_at' => $now],
            ['code' => 'DE', 'name' => 'Germany', 'jurisdiction_type' => 'national', 'country_id' => $countryIds['DE'], 'active' => true, 'created_at' => $now],
        ];
        foreach ($jurisdictions as $row) {
            $db->table('ref_jurisdictions')->ignore(true)->insert($row);
        }

        $localeIds = [];
        foreach ($db->table('ref_locales')->select('id, code')->get()->getResultArray() as $row) {
            $localeIds[$row['code']] = (int) $row['id'];
        }

        $products = [
            ['fristenpilot', 'FristenPilot', 'FristenPilot'],
            ['e_rechnung', 'E-Rechnung readiness', 'E-Rechnung readiness'],
            ['nis2_readiness', 'NIS2 readiness', 'NIS2-Bereitschaft'],
            ['ai_act_article_50', 'EU AI Act – Article 50', 'EU-KI-Verordnung – Artikel 50'],
            ['bfsg', 'Accessibility / BFSG', 'Barrierefreiheit / BFSG'],
            ['gobd', 'GoBD readiness', 'GoBD-Bereitschaft'],
            ['lksg', 'Supply-chain due diligence', 'Lieferketten-Sorgfaltspflichten'],
            ['whistleblowing', 'Whistleblowing readiness', 'Hinweisgeberschutz-Bereitschaft'],
            ['eidas2_eudi', 'eIDAS 2.0 / EUDI', 'eIDAS 2.0 / EUDI'],
            ['rental_cost_checker', 'Rental-cost checker', 'Mietkosten-Prüfer'],
            ['salary_benefits_simulator', 'Salary and benefits simulator', 'Gehalts- und Benefits-Rechner'],
            ['bureaucracy_navigator', 'Bureaucracy navigator', 'Behörden-Navigator'],
            ['qualification_navigator', 'Qualification navigator', 'Qualifikations-Navigator'],
            ['car_cost_calculator', 'Car-cost calculator', 'Autokosten-Rechner'],
            ['caregiver_planner', 'Caregiver planner', 'Pflegeplaner'],
            ['energy_renovation_calculator', 'Energy and renovation calculator', 'Energie- und Sanierungsrechner'],
            ['hr_gdpr', 'HR GDPR toolkit', 'DSGVO-Werkzeug für HR'],
        ];

        foreach ($products as [$key, $englishName, $germanName]) {
            $db->table('products')->ignore(true)->insert([
                'product_key' => $key,
                'product_type' => 'digital_tool',
                'status' => 'planned',
                'default_locale_id' => $localeIds['de'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $product = $db->table('products')->select('id')->where('product_key', $key)->get()->getRowArray();
            if (!$product) {
                continue;
            }
            foreach (['de' => $germanName, 'en' => $englishName] as $localeCode => $name) {
                $db->table('product_translations')->ignore(true)->insert([
                    'product_id' => (int) $product['id'],
                    'locale_id' => $localeIds[$localeCode],
                    'name' => $name,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        $roles = [
            ['platform_admin', 'Platform administrator', 'platform'],
            ['support_agent', 'Platform support agent', 'platform'],
            ['support_viewer', 'Read-only platform support agent', 'platform'],
            ['organisation_owner', 'Organisation owner', 'organisation'],
            ['organisation_admin', 'Organisation administrator', 'organisation'],
            ['organisation_member', 'Organisation member', 'organisation'],
            ['partner_admin', 'Partner administrator', 'partner'],
            ['partner_consultant', 'Partner consultant', 'partner'],
            ['product_manager', 'Product manager', 'product'],
        ];
        foreach ($roles as [$key, $name, $scope]) {
            $db->table('access_roles')->ignore(true)->insert([
                'role_key' => $key,
                'name' => $name,
                'scope_type' => $scope,
                'description' => $name,
                'is_system' => true,
                'created_at' => $now,
            ]);
        }

        $permissions = [
            'platform.manage', 'organisation.view', 'organisation.manage',
            'organisation.members.manage', 'product.access', 'product.manage',
            'assessment.create', 'assessment.view', 'assessment.export', 'assessment.review.manage',
            'partner.relationship.manage', 'partner.client.view',
            'partner.assessment.manage', 'billing.view', 'billing.manage',
            'course.enrol', 'course.manage', 'service.request',
            'service.manage', 'audit.view', 'retention.manage',
            'data.deletion.manage',
            'platform.roles.manage', 'platform.users.manage', 'platform.organisations.view', 'platform.products.manage',
            'platform.audit.view', 'platform.settings.manage',
            'support.cases.view', 'support.cases.manage', 'support.accounts.assist', 'support.audit.view',
        ];
        foreach ($permissions as $permission) {
            $db->table('access_permissions')->ignore(true)->insert([
                'permission_key' => $permission,
                'description' => $permission,
                'created_at' => $now,
            ]);
        }

        $roleIds = [];
        foreach ($db->table('access_roles')->select('id, role_key')->get()->getResultArray() as $row) {
            $roleIds[$row['role_key']] = (int) $row['id'];
        }
        $permissionIds = [];
        foreach ($db->table('access_permissions')->select('id, permission_key')->get()->getResultArray() as $row) {
            $permissionIds[$row['permission_key']] = (int) $row['id'];
        }

        $rolePermissions = [
            'platform_admin' => $permissions,
            'support_agent' => [
                'support.cases.view', 'support.cases.manage',
                'support.accounts.assist', 'support.audit.view',
            ],
            'support_viewer' => [
                'support.cases.view',
            ],
            'organisation_owner' => [
                'organisation.view', 'organisation.manage', 'organisation.members.manage',
                'product.access', 'assessment.create', 'assessment.view', 'assessment.export', 'assessment.review.manage',
                'partner.relationship.manage', 'billing.view', 'billing.manage',
                'course.enrol', 'service.request', 'audit.view',
            ],
            'organisation_admin' => [
                'organisation.view', 'organisation.members.manage', 'product.access',
                'assessment.create', 'assessment.view', 'assessment.export', 'assessment.review.manage',
                'billing.view', 'course.enrol', 'service.request',
            ],
            'organisation_member' => [
                'organisation.view', 'product.access', 'assessment.create',
                'assessment.view', 'course.enrol', 'service.request',
            ],
            'partner_admin' => [
                'organisation.view', 'organisation.members.manage',
                'partner.relationship.manage', 'partner.client.view',
                'partner.assessment.manage', 'course.enrol', 'service.request',
            ],
            'partner_consultant' => [
                'organisation.view', 'partner.client.view',
                'partner.assessment.manage', 'course.enrol', 'service.request',
            ],
            'product_manager' => [
                'product.manage', 'assessment.view', 'assessment.review.manage', 'course.manage',
            ],
        ];

        foreach ($rolePermissions as $roleKey => $permissionKeys) {
            foreach ($permissionKeys as $permissionKey) {
                if (isset($roleIds[$roleKey], $permissionIds[$permissionKey])) {
                    $db->table('role_permissions')->ignore(true)->insert([
                        'role_id' => $roleIds[$roleKey],
                        'permission_id' => $permissionIds[$permissionKey],
                        'created_at' => $now,
                    ]);
                }
            }
        }
    }
}
