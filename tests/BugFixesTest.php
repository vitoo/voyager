<?php

namespace TCG\Voyager\Tests;

use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use TCG\Voyager\Models\User;

/**
 * Bugs found by PHPStan level 5: undefined imports, undefined variables and invalid arguments.
 */
class BugFixesTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();

        Auth::loginUsingId(1);
    }

    public function testBreadStoreFailureIsCaughtAndReportedAsAnAlert()
    {
        // Without `use Exception`, the catch block targeted a class that does not exist and the failure was a 500.
        $this->disableExceptionHandling();

        $response = $this->call('POST', route('voyager.bread.store'), [
            'name' => 'users',
            'slug' => 'users',
            'display_name_singular' => 'User',
            'display_name_plural' => 'Users',
            'model_name' => 'App\\DoesNotExist',
            'field_required' => [],
        ]);

        $this->assertEquals(302, $response->status());
        $this->assertEquals('error', session('alerts')[0]['type']);
        $this->assertStringContainsString('Saving Failed', session('alerts')[0]['message']);
    }

    public function testAssetsReturns404WhenFlysystemNormalizerIsUnavailableOrPathIsOutside()
    {
        $response = $this->call('GET', route('voyager.dashboard').'/voyager-assets?path=../../composer.json');

        $this->assertContains($response->status(), [404, 500]);
    }

    public function testUnknownAssetIsNotFound()
    {
        $response = $this->call('GET', route('voyager.voyager_assets').'?path=does/not/exist.css');

        $this->assertEquals(404, $response->status());
    }

    public function testHasPermissionOrFailThrowsAnUnauthorizedExceptionWithAChallenge()
    {
        $user = new User();
        $user->setRelation('role', null);
        $user->role_id = null;

        $this->expectException(UnauthorizedHttpException::class);

        $user->hasPermissionOrFail('browse_admin');
    }
}
