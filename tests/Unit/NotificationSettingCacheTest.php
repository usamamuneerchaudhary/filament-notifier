<?php

namespace Usamamuneerchaudhary\Notifier\Tests\Unit;

use Illuminate\Support\Facades\DB;
use Usamamuneerchaudhary\Notifier\Models\NotificationSetting;
use Usamamuneerchaudhary\Notifier\Tests\TestCase;

class NotificationSettingCacheTest extends TestCase
{
    public function test_repeated_reads_hit_the_database_once(): void
    {
        NotificationSetting::set('rate_limiting', ['enabled' => true]);

        DB::enableQueryLog();

        NotificationSetting::get('rate_limiting');
        NotificationSetting::get('rate_limiting');
        NotificationSetting::get('rate_limiting');

        $this->assertCount(1, DB::getQueryLog());
    }

    public function test_saving_a_setting_forgets_the_cached_value(): void
    {
        NotificationSetting::set('analytics', ['enabled' => true]);
        $this->assertSame(['enabled' => true], NotificationSetting::get('analytics'));

        NotificationSetting::set('analytics', ['enabled' => false]);

        $this->assertSame(['enabled' => false], NotificationSetting::get('analytics'));
    }

    public function test_a_missing_setting_is_cached_but_still_returns_each_default(): void
    {
        $this->assertSame('a', NotificationSetting::get('missing', 'a'));
        $this->assertSame('b', NotificationSetting::get('missing', 'b'));

        NotificationSetting::set('missing', 'stored');

        $this->assertSame('stored', NotificationSetting::get('missing', 'b'));
    }

    public function test_deleting_a_setting_forgets_it(): void
    {
        NotificationSetting::set('queue_name', 'mail');
        NotificationSetting::get('queue_name');

        NotificationSetting::where('key', 'queue_name')->first()->delete();

        $this->assertSame('default', NotificationSetting::get('queue_name', 'default'));
    }

    public function test_the_cache_can_be_turned_off(): void
    {
        config()->set('notifier.cache.settings_ttl', 0);
        NotificationSetting::set('enabled', true);

        DB::enableQueryLog();

        NotificationSetting::get('enabled');
        NotificationSetting::get('enabled');

        $this->assertCount(2, DB::getQueryLog());
    }
}
