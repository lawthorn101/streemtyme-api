<?php

namespace App\Console\Commands;

use App\Models\FilterProvider;
use Illuminate\Console\Command;

/**
 * Manual on/off switch for one filter_providers row, until the planned
 * admin dashboard exists to do this from a UI instead. Doesn't delete the
 * row - a later `filter-providers:sync --apply` would just re-add a
 * deleted one, since it has no memory of what was turned off on purpose.
 */
class ToggleFilterProvider extends Command
{
    protected $signature = 'filter-providers:toggle {name} {state : on or off}';

    protected $description = 'Turn a filter_providers row on or off without deleting it.';

    public function handle(): int
    {
        $name = $this->argument('name');
        $state = $this->argument('state');

        if (! in_array($state, ['on', 'off'], true)) {
            $this->error('State must be "on" or "off".');

            return self::FAILURE;
        }

        $provider = FilterProvider::where('name', $name)->first();
        if (! $provider) {
            $this->error("No filter_providers row named \"{$name}\". Run filter-providers:sync to see what's discovered.");

            return self::FAILURE;
        }

        $provider->update(['use_provider' => $state === 'on']);
        $this->info("\"{$name}\" is now ".($state === 'on' ? 'ON (shown as a filter)' : 'OFF (hidden)').'.');

        return self::SUCCESS;
    }
}
