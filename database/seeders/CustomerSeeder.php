<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class CustomerSeeder extends Seeder
{
    public function run(): void
    {
        $path = database_path('seeders/data/customers_snapshot.json');

        if (! File::exists($path)) {
            throw new RuntimeException("Customer snapshot file not found at [{$path}].");
        }

        /** @var array{customers?: list<array<string, mixed>>, addresses?: list<array<string, mixed>>} $data */
        $data = json_decode((string) File::get($path), true, 512, JSON_THROW_ON_ERROR);

        $userColumns = array_flip(Schema::getColumnListing('users'));
        $addressColumns = array_flip(Schema::getColumnListing('addresses'));

        DB::transaction(function () use ($data, $userColumns, $addressColumns): void {
            $userIdMap = [];
            $customerCount = 0;
            $addressCount = 0;

            foreach ($data['customers'] ?? [] as $row) {
                $email = (string) ($row['email'] ?? '');
                if ($email === '') {
                    continue;
                }

                $oldId = $row['id'] ?? null;
                $payload = array_intersect_key($row, $userColumns);
                unset($payload['id'], $payload['email']);

                DB::table('users')->updateOrInsert(['email' => $email], $payload);

                $newId = DB::table('users')->where('email', $email)->value('id');
                if ($oldId !== null && $newId !== null) {
                    $userIdMap[(int) $oldId] = (int) $newId;
                }

                $customerCount++;
            }

            foreach ($data['addresses'] ?? [] as $row) {
                $oldUserId = (int) ($row['user_id'] ?? 0);
                $newUserId = $userIdMap[$oldUserId] ?? null;
                if ($newUserId === null) {
                    continue;
                }

                $payload = array_intersect_key($row, $addressColumns);
                unset($payload['id'], $payload['user_id']);

                DB::table('addresses')->updateOrInsert(
                    [
                        'user_id' => $newUserId,
                        'street_line1' => $row['street_line1'] ?? '',
                        'postal_code' => $row['postal_code'] ?? null,
                    ],
                    $payload,
                );

                $addressCount++;
            }

            $this->command?->info("Seeded {$customerCount} customers and {$addressCount} addresses.");
        });
    }
}
