<?php

namespace TCG\Voyager\Tests;

use Illuminate\Support\Facades\Hash;
use Symfony\Component\Console\Tester\CommandTester;
use TCG\Voyager\Commands\AdminCommand;
use TCG\Voyager\Facades\Voyager;
use TCG\Voyager\Models\User;

class AdminCommandTest extends TestCase
{
    private function run_command(array $arguments, array $inputs = []): CommandTester
    {
        $command = new AdminCommand();
        $command->setLaravel($this->app);

        $tester = new CommandTester($command);
        $tester->setInputs($inputs);
        $tester->execute($arguments);

        return $tester;
    }

    public function testExistingUserBecomesAdministrator()
    {
        $user = User::factory()->create(['role_id' => null]);

        $tester = $this->run_command(['email' => $user->email]);

        $this->assertEquals(0, $tester->getStatusCode());
        $this->assertStringContainsString('The user now has full access to your site.', $tester->getDisplay());
        $adminRole = Voyager::model('Role')->where('name', 'admin')->first();
        $this->assertEquals($adminRole->id, $user->fresh()->role_id);
        $this->assertEquals(Voyager::model('Permission')->count(), $adminRole->permissions()->count());
    }

    public function testCreatingAUserAsAdministrator()
    {
        $tester = $this->run_command(
            ['email' => 'new-admin@example.com', '--create' => true],
            ['New Admin', 'secret-pass', 'secret-pass']
        );

        $this->assertEquals(0, $tester->getStatusCode());
        $this->assertStringContainsString('Creating admin account', $tester->getDisplay());
        $user = User::where('email', 'new-admin@example.com')->first();
        $this->assertNotNull($user);
        $this->assertTrue(Hash::check('secret-pass', $user->password));
        $this->assertEquals('admin', $user->role->name);
    }

    public function testPasswordsMismatchStopsTheCommandWithoutCreatingAUser()
    {
        $tester = $this->run_command(
            ['email' => 'nobody@example.com', '--create' => true],
            ['Nobody', 'one', 'two']
        );

        $this->assertEquals(0, $tester->getStatusCode());
        $this->assertStringContainsString("Passwords don't match", $tester->getDisplay());
        $this->assertStringNotContainsString('full access', $tester->getDisplay());
        $this->assertNull(User::where('email', 'nobody@example.com')->first());
    }

    public function testExistingEmailStopsTheCommand()
    {
        $user = User::factory()->create();

        $tester = $this->run_command(['email' => $user->email, '--create' => true], ['Dup', 'x', 'x']);

        $this->assertStringContainsString('exists already', $tester->getDisplay());
        $this->assertStringNotContainsString('full access', $tester->getDisplay());
        $this->assertEquals(1, User::where('email', $user->email)->count());
    }
}
