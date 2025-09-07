<?php
// app/Console/Commands/CreateApiClient.php - Simplified

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use App\Models\User;

class CreateApiClient extends Command
{
    protected $signature = 'api:create-client {name} {code} {customer_id} {--webhook=}';

    protected $description = 'Create API client for logistics integration';

    public function handle()
    {
        $name = $this->argument('name');
        $code = $this->argument('code');
        $customerId = $this->argument('customer_id');
        $webhookUrl = $this->option('webhook');

        // Check if client exists
        if (User::where('client_code', $code)->exists()) {
            $this->error("Client code '{$code}' already exists!");
            return 1;
        }

        // Generate password
        $password = Str::random(16);

        // Create client
        User::create([
            'name' => $name,
            'email' => $code . '@api.simbalogistics.com',
            'password' => Hash::make($password),
            'client_name' => $name,
            'client_code' => $code,
            'webhook_url' => $webhookUrl,
            'customer_id' => $customerId,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->info('API Client Created!');
        $this->line("Name: {$name}");
        $this->line("Code: {$code}");
        $this->line("Customer ID: {$customerId}");
        $this->line("Webhook: " . ($webhookUrl ?: 'Not set'));
        $this->line('');
        $this->warn("Client Code: {$code}");
        $this->warn("Password: {$password}");

        return 0;
    }
}
