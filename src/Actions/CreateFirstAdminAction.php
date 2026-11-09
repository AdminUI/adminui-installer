<?php

namespace AdminUI\AdminUIInstaller\Actions;

use AdminUI\AdminUI\Models\Admin;
use AdminUI\AdminUI\Models\AdminContact;
use AdminUI\AdminUI\Models\AdminContract;
use AdminUI\AdminUI\Models\Configuration;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CreateFirstAdminAction
{
    public function execute(array $data)
    {
        DB::transaction(function () use ($data) {
            $adminModel = app(Admin::class);
            $admin = $adminModel::create($data);

            $contact = new AdminContact;
            $contact->admin_id = $admin->id;
            $contact->save();

            $contract = new AdminContract;
            $contract->admin_id = $admin->id;
            $contract->save();

            $this->saveCompanyName($data['company']);

            $admin->assignRole('Super Admin');
            $admin->syncPermissions([]);

            Auth::guard('admin')->login($admin);
        });
    }

    /**
     * The seeders create the `company` setting, but if it's missing it is created here, with the same details the
     * seeder gives it, instead of failing the registration.
     */
    protected function saveCompanyName(string $company): void
    {
        $config = Configuration::firstOrNew(['name' => 'company']);

        if (! $config->exists) {
            $config->label = 'Company Name';
            $config->section = 'details';
            $config->type = 'text';
            $config->is_core = true;
        }

        $config->value = $company;
        $config->save();
    }
}
