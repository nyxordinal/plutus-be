<?php

use App\MaintenanceMode;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

class AnnouncementTest extends TestCase
{
    private const ADMIN = '/public/v1/admin/announcement';
    private const BANNER = '/public/v1/announcement';

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        $this->app['db']->purge('sqlite');
        Schema::create('users', function ($table) {
            $table->increments('id');
        });
        require_once __DIR__.'/../database/migrations/2026_12_23_000000_add_announcements.php';
        (new AddAnnouncements())->up();
        require_once __DIR__.'/../database/migrations/2026_12_23_000001_create_maintenance_mode.php';
        (new CreateMaintenanceMode())->up();
    }

    public function testMaintenanceAccess()
    {
        $status = '/public/v1/maintenance';
        $toggle = '/public/v1/admin/maintenance';
        $this->get($status)->seeJson(['enabled' => false, 'blocked' => false]);
        $this->put($toggle, ['enabled' => true])->seeStatusCode(401);
        $this->assertFalse(MaintenanceMode::enabled());
        $this->actingAs(new User(), 'user');
        $this->put($toggle, ['enabled' => true, 'is_admin' => true])->seeStatusCode(403);
        $this->assertFalse(MaintenanceMode::enabled());
        $admin = new User();
        $admin->is_admin = true;
        $this->actingAs($admin, 'user');
        $this->put($toggle, ['enabled' => true])->seeJson(['enabled' => true, 'blocked' => false]);
        $this->get(self::ADMIN)->seeStatusCode(200);
        $this->actingAs(new User(), 'user');
        $this->get($status)->seeJson(['blocked' => true]);
        $this->get('/public/v1/expense')->seeStatusCode(503)->seeJson(['code' => 'MAINTENANCE']);
        $this->post('/public/v1/income')->seeStatusCode(503);
        $this->post('/public/v1/auth/register')->seeStatusCode(503);
        $this->put($toggle, ['enabled' => false, 'is_admin' => true])->seeStatusCode(403);
        $this->assertTrue(MaintenanceMode::enabled());
        $this->actingAs($admin, 'user');
        $this->put($toggle, ['enabled' => false])->seeJson(['enabled' => false]);
        $this->actingAs(new User(), 'user');
        $this->get($status)->seeJson(['blocked' => false]);
    }

    public function testMaintenanceGuest()
    {
        MaintenanceMode::set(true);
        $this->put('/public/v1/admin/maintenance', ['enabled' => false])->seeStatusCode(401);
        $this->assertTrue(MaintenanceMode::enabled());
        $this->get('/public/v1/maintenance')->seeJson(['blocked' => true]);
        $this->get('/public/v1/setting')->seeStatusCode(503);
        $this->get('/public/v1/login-state')->seeStatusCode(200);
    }

    public function testGuestAccess()
    {
        $this->get(self::BANNER)->seeJson(['en' => '', 'id' => '']);
        $this->get(self::ADMIN)->seeStatusCode(401);
        $this->put(self::ADMIN, [])->seeStatusCode(401);
    }

    public function testRegularUserCannotManage()
    {
        $this->actingAs(new User(), 'user');
        $this->get(self::ADMIN)->seeStatusCode(403);
        $this->put(self::ADMIN, [])->seeStatusCode(403);
    }

    public function testPublication()
    {
        $admin = new User();
        $admin->is_admin = true;
        $this->actingAs($admin, 'user');
        $notice = ['en' => 'Maintenance', 'id' => 'Pemeliharaan', 'published' => false];
        $this->put(self::ADMIN, $notice)->seeStatusCode(200);
        $this->get(self::ADMIN)->seeJson($notice);
        $this->get(self::BANNER)->seeJson(['en' => '', 'id' => '']);
        $notice['published'] = true;
        $this->put(self::ADMIN, $notice)->seeStatusCode(200);
        $this->get(self::BANNER)->seeJson(['en' => 'Maintenance', 'id' => 'Pemeliharaan']);
        $notice['published'] = false;
        $this->put(self::ADMIN, $notice)->seeStatusCode(200);
        $this->get(self::BANNER)->seeJson(['en' => '', 'id' => '']);
        $this->get(self::ADMIN)->seeJson($notice);
        $this->put(self::ADMIN, ['en' => ' ', 'id' => '', 'published' => true])->seeStatusCode(422);
    }
}
