<?php

namespace TCG\Voyager\Tests;

use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use TCG\Voyager\Http\Controllers\VoyagerCompassController;
use TCG\Voyager\Http\Controllers\VoyagerMediaController;

/**
 * Correctifs du fork pour les avis sans correctif publié
 * (CVE-2025-32931 injection d'arguments, CVE-2024-55415 path traversal Compass,
 * CVE-2024-55417 écriture de fichier via /admin/media/upload).
 */
class SecurityFixesTest extends TestCase
{
    private string $logName = 'voyager-security-test.log';

    public function setUp(): void
    {
        parent::setUp();

        class_exists(VoyagerCompassController::class);
        $logViewerFile = new \ReflectionProperty(\TCG\Voyager\Http\Controllers\LogViewer::class, 'file');
        $logViewerFile->setAccessible(true);
        $logViewerFile->setValue(null, null);

        $this->app['env'] = 'local';
        Auth::loginUsingId(1);
        file_put_contents(storage_path('logs/'.$this->logName), "[2026-01-01 10:00:00] local.ERROR: boom\n");
    }

    public function tearDown(): void
    {
        @unlink(storage_path('logs/'.$this->logName));

        parent::tearDown();
    }

    private function compass(string $method, array $parameters): mixed
    {
        $request = Request::create('/admin/compass', $method, $parameters);
        $this->app->instance('request', $request);

        return $this->app->make(VoyagerCompassController::class)->index($request);
    }

    public function test_compass_runs_no_command_by_default(): void
    {
        $view = $this->compass('POST', ['command' => 'list', 'args' => '--raw']);

        $this->assertSame('Command not allowed.', $view->getData()['artisan_output']);
    }

    public function test_compass_runs_an_allowlisted_command(): void
    {
        config(['voyager.compass_allowed_commands' => ['list']]);

        $view = $this->compass('POST', ['command' => 'list', 'args' => '--raw']);

        $this->assertStringContainsString('about', $view->getData()['artisan_output']);
    }

    #[DataProvider('injectedArgumentsProvider')]
    public function test_compass_refuses_injected_arguments(string $args): void
    {
        config(['voyager.compass_allowed_commands' => ['list']]);

        $view = $this->compass('POST', ['command' => 'list', 'args' => $args]);

        $this->assertSame('Invalid arguments.', $view->getData()['artisan_output']);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function injectedArgumentsProvider(): array
    {
        return [
            'point-virgule' => ['--raw; id'],
            'pipe' => ['--raw | id'],
            'sous-shell' => ['$(id)'],
            'guillemets' => ['"--raw"'],
        ];
    }

    #[DataProvider('forgedLogNamesProvider')]
    public function test_compass_refuses_log_names_outside_the_logs_directory(string $parameter, string $name): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->compass('GET', [$parameter => base64_encode($name)]);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function forgedLogNamesProvider(): array
    {
        return [
            'download remontant' => ['download', '../../.env'],
            'download absolu' => ['download', '/etc/passwd'],
            'download non .log' => ['download', 'laravel.txt'],
            'suppression remontante' => ['del', '../../composer.json'],
            'affichage remontant' => ['log', '../../.env'],
        ];
    }

    public function test_compass_refuses_a_log_name_that_is_not_base64(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->compass('GET', ['download' => '!!!']);
    }

    public function test_compass_still_downloads_a_real_log_file(): void
    {
        $response = $this->compass('GET', ['download' => base64_encode($this->logName)]);

        $this->assertInstanceOf(BinaryFileResponse::class, $response);
    }

    public function test_compass_deletes_only_inside_the_logs_directory(): void
    {
        $this->compass('GET', ['del' => base64_encode($this->logName)]);

        $this->assertFileDoesNotExist(storage_path('logs/'.$this->logName));
        $this->assertFileExists(base_path('composer.json'));
    }

    private function upload(UploadedFile $file, array $parameters = []): array
    {
        Storage::fake('public');
        config(['voyager.storage.disk' => 'public', 'voyager.media.allowed_mimetypes' => '*']);

        $request = Request::create('/admin/media/upload', 'POST', $parameters + ['upload_path' => 'docs/'], [], ['file' => $file]);

        return $this->app->make(VoyagerMediaController::class)->upload($request)->getData(true);
    }

    #[DataProvider('forbiddenFileNamesProvider')]
    public function test_media_upload_refuses_executable_or_active_content(string $fileName): void
    {
        $result = $this->upload(UploadedFile::fake()->createWithContent($fileName, '<?php echo 1;'));

        $this->assertFalse($result['success']);
        Storage::disk('public')->assertDirectoryEmpty('docs');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function forbiddenFileNamesProvider(): array
    {
        return [
            'php' => ['shell.php'],
            'php majuscules' => ['shell.PHP'],
            'phtml' => ['shell.phtml'],
            'php5' => ['shell.php5'],
            'phar' => ['shell.phar'],
            'double extension' => ['shell.php.jpg'],
            'htaccess' => ['.htaccess'],
            'svg' => ['image.svg'],
            'html' => ['page.html'],
        ];
    }

    #[DataProvider('traversalParametersProvider')]
    public function test_media_upload_refuses_path_traversal(array $parameters): void
    {
        $result = $this->upload(UploadedFile::fake()->createWithContent('note.txt', 'ok'), $parameters);

        $this->assertFalse($result['success']);
    }

    /**
     * @return array<string, array{0: array<string, string>}>
     */
    public static function traversalParametersProvider(): array
    {
        return [
            'dossier remontant' => [['upload_path' => '../../public/']],
            'nom remontant' => [['filename' => '../../shell']],
            'nom avec antislash' => [['filename' => '..\\shell']],
        ];
    }

    public function test_media_upload_still_accepts_a_harmless_file(): void
    {
        $result = $this->upload(UploadedFile::fake()->createWithContent('note.txt', 'ok'));

        $this->assertTrue($result['success']);
        Storage::disk('public')->assertExists('docs/note.txt');
    }
}
