<?php

namespace Modules\Adverts\Providers;

use Illuminate\Support\Facades\Gate;
use Modules\Adverts\Model\Attribute\Model as Attribute;
use Modules\Adverts\Model\Category\Model as Category;
use Modules\Adverts\Model\Listing\Model as Listing;
use Modules\Adverts\Policies\AttributePolicy;
use Modules\Adverts\Policies\CategoryPolicy;
use Modules\Adverts\Policies\ListingPolicy;
use Nwidart\Modules\Support\ModuleServiceProvider;

class AdvertsServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Adverts';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'adverts';

    /**
     * Command classes to register.
     *
     * @var string[]
     */
    // protected array $commands = [];

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();

        Gate::policy(Listing::class, ListingPolicy::class);
        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(Attribute::class, AttributePolicy::class);
    }

    /**
     * Define module schedules.
     *
     * @param  $schedule
     */
    // protected function configureSchedules(Schedule $schedule): void
    // {
    //     $schedule->command('inspire')->hourly();
    // }
}
