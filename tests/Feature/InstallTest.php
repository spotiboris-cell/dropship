<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class InstallTest extends TestCase
{
    use RefreshDatabase;

    public function test_test_version_is_locked_with_a_password(): void
    {
        config(['shop.test_password' => 'probna-lozinka']);

        $this->get('/up')->assertUnauthorized()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/', ['Authorization' => 'Basic '.base64_encode('bilo:pogresna')])->assertUnauthorized();
        $this->get('/', ['Authorization' => 'Basic '.base64_encode('bilo:probna-lozinka')])->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_shop_is_open_without_a_test_password(): void
    {
        $this->get('/')->assertOk()->assertHeaderMissing('X-Robots-Tag');
    }

    public function test_install_needs_a_long_password_and_never_changes_the_admin(): void
    {
        $this->app->useStoragePath(sys_get_temp_dir().'/webshop-test');
        config(['shop.admin_email' => 'vlasnica@primjer.test', 'shop.admin_password' => 'kratka']);
        $this->artisan('shop:install')->assertFailed();
        $this->assertSame(0, User::count());

        config(['shop.admin_password' => 'dovoljno-duga-lozinka']);
        $this->artisan('shop:install')->assertSuccessful();
        config(['shop.admin_password' => 'neka-druga-lozinka-123']);
        $this->artisan('shop:install')->assertSuccessful();

        $this->assertTrue(User::sole()->isAdmin());
        $this->assertTrue(Hash::check('dovoljno-duga-lozinka', User::sole()->password));
    }
}
