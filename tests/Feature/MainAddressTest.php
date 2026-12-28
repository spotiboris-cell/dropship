<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MainAddressTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app['env'] = 'production';
        config(['app.url' => 'https://primjer.test']);
    }

    public function test_other_addresses_lead_to_the_main_one(): void
    {
        $this->get('https://www.primjer.test/pretraga?q=aa%20bb')->assertMovedPermanently()->assertRedirect('https://primjer.test/pretraga?q=aa%20bb');
        $this->get('https://proba.primjer.test/')->assertRedirect('https://primjer.test/');
        $this->get('https://primjer.test/')->assertOk();
    }

    public function test_locked_test_version_is_not_redirected(): void
    {
        config(['shop.test_password' => 'probna-lozinka']);

        $this->get('https://proba.primjer.test/')->assertUnauthorized();
        $this->get('https://proba.primjer.test/', ['Authorization' => 'Basic '.base64_encode('x:probna-lozinka')])->assertOk();
    }
}
