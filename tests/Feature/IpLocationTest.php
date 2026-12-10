<?php

namespace Tests\Feature;

use App\Support\IpLocation;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IpLocationTest extends TestCase
{
    public function test_city_and_country_are_looked_up_once_and_cached(): void
    {
        Http::fake(['ipwho.is/*' => Http::response(['success' => true, 'city' => 'Dhaka', 'country' => 'Bangladesh'])]);

        $this->assertSame('Dhaka, Bangladesh', IpLocation::cityCountry('103.4.145.1'));
        $this->assertSame('Dhaka, Bangladesh', IpLocation::cityCountry('103.4.145.1'));
        $this->assertNull(IpLocation::cityCountry('127.0.0.1'), 'local addresses have no location');
        $this->assertNull(IpLocation::cityCountry('192.168.0.10'));
        Http::assertSentCount(1);
    }

    public function test_a_failed_lookup_waits_before_trying_again(): void
    {
        Http::fake(['ipwho.is/*' => Http::response('down', 503)]);

        $this->assertNull(IpLocation::cityCountry('103.4.145.2'));
        $this->assertNull(IpLocation::cityCountry('103.4.145.2'), 'the device list does not wait on a dead service again');
        Http::assertSentCount(1);

        // the admin's location modal still tries every time
        $this->assertNull(IpLocation::lookup('103.4.145.2'));
        Http::assertSentCount(2);

        $this->travel(11)->minutes();
        IpLocation::cityCountry('103.4.145.2');
        Http::assertSentCount(3);
    }
}
