<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Configuration\Models\State;

class StateSeeder extends Seeder
{
    /**
     * Nigerian states and the Federal Capital Territory (ISO 3166-2:NG codes).
     */
    protected array $states = [
        ['state_code' => 'AB', 'state_name' => 'Abia', 'type' => 'State'],
        ['state_code' => 'AD', 'state_name' => 'Adamawa', 'type' => 'State'],
        ['state_code' => 'AK', 'state_name' => 'Akwa Ibom', 'type' => 'State'],
        ['state_code' => 'AN', 'state_name' => 'Anambra', 'type' => 'State'],
        ['state_code' => 'BA', 'state_name' => 'Bauchi', 'type' => 'State'],
        ['state_code' => 'BY', 'state_name' => 'Bayelsa', 'type' => 'State'],
        ['state_code' => 'BE', 'state_name' => 'Benue', 'type' => 'State'],
        ['state_code' => 'BO', 'state_name' => 'Borno', 'type' => 'State'],
        ['state_code' => 'CR', 'state_name' => 'Cross River', 'type' => 'State'],
        ['state_code' => 'DE', 'state_name' => 'Delta', 'type' => 'State'],
        ['state_code' => 'EB', 'state_name' => 'Ebonyi', 'type' => 'State'],
        ['state_code' => 'ED', 'state_name' => 'Edo', 'type' => 'State'],
        ['state_code' => 'EK', 'state_name' => 'Ekiti', 'type' => 'State'],
        ['state_code' => 'EN', 'state_name' => 'Enugu', 'type' => 'State'],
        ['state_code' => 'FC', 'state_name' => 'Federal Capital Territory', 'type' => 'Federal Capital Territory'],
        ['state_code' => 'GO', 'state_name' => 'Gombe', 'type' => 'State'],
        ['state_code' => 'IM', 'state_name' => 'Imo', 'type' => 'State'],
        ['state_code' => 'JI', 'state_name' => 'Jigawa', 'type' => 'State'],
        ['state_code' => 'KD', 'state_name' => 'Kaduna', 'type' => 'State'],
        ['state_code' => 'KN', 'state_name' => 'Kano', 'type' => 'State'],
        ['state_code' => 'KT', 'state_name' => 'Katsina', 'type' => 'State'],
        ['state_code' => 'KE', 'state_name' => 'Kebbi', 'type' => 'State'],
        ['state_code' => 'KO', 'state_name' => 'Kogi', 'type' => 'State'],
        ['state_code' => 'KW', 'state_name' => 'Kwara', 'type' => 'State'],
        ['state_code' => 'LA', 'state_name' => 'Lagos', 'type' => 'State'],
        ['state_code' => 'NA', 'state_name' => 'Nasarawa', 'type' => 'State'],
        ['state_code' => 'NI', 'state_name' => 'Niger', 'type' => 'State'],
        ['state_code' => 'OG', 'state_name' => 'Ogun', 'type' => 'State'],
        ['state_code' => 'ON', 'state_name' => 'Ondo', 'type' => 'State'],
        ['state_code' => 'OS', 'state_name' => 'Osun', 'type' => 'State'],
        ['state_code' => 'OY', 'state_name' => 'Oyo', 'type' => 'State'],
        ['state_code' => 'PL', 'state_name' => 'Plateau', 'type' => 'State'],
        ['state_code' => 'RI', 'state_name' => 'Rivers', 'type' => 'State'],
        ['state_code' => 'SO', 'state_name' => 'Sokoto', 'type' => 'State'],
        ['state_code' => 'TA', 'state_name' => 'Taraba', 'type' => 'State'],
        ['state_code' => 'YO', 'state_name' => 'Yobe', 'type' => 'State'],
        ['state_code' => 'ZA', 'state_name' => 'Zamfara', 'type' => 'State'],
    ];

    /**
     * Seed the states into the states table.
     */
    public function run(): void
    {
        foreach ($this->states as $state) {
            State::updateOrCreate(
                ['state_code' => $state['state_code']],
                [
                    'state_name' => $state['state_name'],
                    'type' => $state['type'] ?? null,
                ]
            );
        }

        $this->command->info('States seeded successfully. Total: ' . count($this->states));
    }
}
