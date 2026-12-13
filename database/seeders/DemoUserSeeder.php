<?php

namespace Database\Seeders;

use App\Enums\SystemRole;
use App\Enums\UserRole;
use App\Models\Address;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoUserSeeder extends Seeder
{
    public const string PASSWORD = 'password';

    /**
     * Seed a super admin, a store manager, and a few demo customers.
     */
    public function run(): void
    {
        $this->seedAdmin();
        $this->seedStoreManager();
        // $this->seedCustomers();
    }

    private function seedAdmin(): void
    {
        $admin = $this->createUser([
            'email' => 'admin@karimasyari.test',
            'name' => 'Super Admin Karima',
            'first_name' => 'Super',
            'last_name' => 'Admin',
            'phone' => '081100000001',
        ], UserRole::Admin);

        $admin->syncRoles([SystemRole::SuperAdmin->value]);
    }

    private function seedStoreManager(): void
    {
        $manager = $this->createUser([
            'email' => 'manager@karimasyari.test',
            'name' => 'Store Manager Karima',
            'first_name' => 'Store',
            'last_name' => 'Manager',
            'phone' => '081100000002',
        ], UserRole::Admin);

        $manager->syncRoles([SystemRole::StoreManager->value]);
    }

    // private function seedCustomers(): void
    // {
    //     $customers = [
    //         [
    //             'name' => 'Aisyah Rahmawati',
    //             'first_name' => 'Aisyah',
    //             'last_name' => 'Rahmawati',
    //             'email' => 'aisyah@karimasyari.test',
    //             'phone' => '081234567801',
    //             'address' => [
    //                 'street_line1' => 'Jl. Kemang Raya No. 12',
    //                 'city' => 'Jakarta Selatan',
    //                 'province' => 'DKI Jakarta',
    //                 'postal_code' => '12730',
    //                 'rajaongkir_destination_id' => '152',
    //             ],
    //         ],
    //         [
    //             'name' => 'Budi Santoso',
    //             'first_name' => 'Budi',
    //             'last_name' => 'Santoso',
    //             'email' => 'budi@karimasyari.test',
    //             'phone' => '081234567802',
    //             'address' => [
    //                 'street_line1' => 'Jl. Braga No. 45',
    //                 'city' => 'Bandung',
    //                 'province' => 'Jawa Barat',
    //                 'postal_code' => '40111',
    //                 'rajaongkir_destination_id' => '23',
    //             ],
    //         ],
    //         [
    //             'name' => 'Citra Lestari',
    //             'first_name' => 'Citra',
    //             'last_name' => 'Lestari',
    //             'email' => 'citra@karimasyari.test',
    //             'phone' => '081234567803',
    //             'address' => [
    //                 'street_line1' => 'Jl. Darmo No. 88',
    //                 'street_line2' => 'Blok B2',
    //                 'city' => 'Surabaya',
    //                 'province' => 'Jawa Timur',
    //                 'postal_code' => '60240',
    //                 'rajaongkir_destination_id' => '444',
    //             ],
    //         ],
    //         [
    //             'name' => 'Dimas Prasetyo',
    //             'first_name' => 'Dimas',
    //             'last_name' => 'Prasetyo',
    //             'email' => 'dimas@karimasyari.test',
    //             'phone' => '081234567804',
    //             'address' => [
    //                 'street_line1' => 'Jl. Malioboro No. 7',
    //                 'city' => 'Yogyakarta',
    //                 'province' => 'DI Yogyakarta',
    //                 'postal_code' => '55271',
    //                 'rajaongkir_destination_id' => '501',
    //             ],
    //         ],
    //         [
    //             'name' => 'Eka Putri Anggraini',
    //             'first_name' => 'Eka',
    //             'last_name' => 'Putri',
    //             'email' => 'eka@karimasyari.test',
    //             'phone' => '081234567805',
    //             'address' => [
    //                 'street_line1' => 'Jl. Pemuda No. 21',
    //                 'city' => 'Semarang',
    //                 'province' => 'Jawa Tengah',
    //                 'postal_code' => '50132',
    //                 'rajaongkir_destination_id' => '399',
    //             ],
    //         ],
    //     ];

    //     foreach ($customers as $customer) {
    //         $address = $customer['address'];
    //         unset($customer['address']);

    //         $user = $this->createUser($customer, UserRole::Customer);
    //         $user->syncRoles([]);

    //         Address::query()->updateOrCreate(
    //             [
    //                 'user_id' => $user->id,
    //                 'is_default_shipping' => true,
    //             ],
    //             [
    //                 'full_name' => $customer['name'],
    //                 'phone' => $customer['phone'],
    //                 'street_line1' => $address['street_line1'],
    //                 'street_line2' => $address['street_line2'] ?? null,
    //                 'city' => $address['city'],
    //                 'province' => $address['province'],
    //                 'postal_code' => $address['postal_code'],
    //                 'country_code' => 'ID',
    //                 'rajaongkir_destination_id' => $address['rajaongkir_destination_id'],
    //                 'is_default_billing' => true,
    //             ],
    //         );
    //     }
    // }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createUser(array $attributes, UserRole $role): User
    {
        $user = User::query()->updateOrCreate(
            ['email' => $attributes['email']],
            [
                ...$attributes,
                'locale' => 'id',
                'password' => self::PASSWORD,
            ],
        );

        $user->forceFill([
            'role' => $role,
            'has_password' => true,
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();

        return $user->refresh();
    }
}
