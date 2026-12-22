<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SettingTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_are_read_once_and_stay_current(): void
    {
        Setting::put('assistant.opens', '9');

        DB::enableQueryLog();
        $this->assertSame('9', Setting::get('assistant.opens'));
        $this->assertNull(Setting::get('assistant.closes'));
        $this->assertSame('fallback', Setting::get('assistant.notes', 'fallback'));
        $this->assertCount(1, DB::getQueryLog()); // one read for every key

        Setting::put('assistant.opens', '10');
        $this->assertSame('10', Setting::get('assistant.opens'));

        DB::table('settings')->where('key', 'assistant.opens')->update(['value' => '11']); // saved by another request
        app()->forgetScopedInstances(); // what the queue worker does before each job
        $this->assertSame('11', Setting::get('assistant.opens'));
    }
}
