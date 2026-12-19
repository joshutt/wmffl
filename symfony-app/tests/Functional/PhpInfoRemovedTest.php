<?php

namespace App\Tests\Functional;

use App\Exception\LegacyRouteNotFoundException;
use App\LegacyBridge;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Security review 2026-11-15, C1 / P-C1: football/info.php called phpinfo()
 * with no access check, and because public/index.php loads .env/.env.local
 * first, its output disclosed APP_SECRET, DATABASE_URL and MAILER_DSN.
 *
 * The kernel alone 404s /info whether or not the file exists (the catch-all
 * legacy route only defers to LegacyBridge from the real front controller),
 * so this also asserts LegacyBridge refuses to map the URLs, and that no
 * phpinfo() call comes back anywhere in the legacy tree or scripts.
 */
class PhpInfoRemovedTest extends WebTestCase
{
    /** @return iterable<string, array{string}> */
    public static function infoPaths(): iterable
    {
        yield '/info' => ['/info'];
        yield '/info.php' => ['/info.php'];
    }

    #[DataProvider('infoPaths')]
    public function testKernelReturns404(string $path): void
    {
        $client = static::createClient();
        $client->request('GET', $path);

        $this->assertResponseStatusCodeSame(404);
    }

    #[DataProvider('infoPaths')]
    public function testLegacyBridgeDoesNotMapThePath(string $path): void
    {
        $this->expectException(LegacyRouteNotFoundException::class);
        LegacyBridge::getLegacyScript(Request::create($path));
    }

    public function testNoPhpinfoCallInLegacyCodeOrScripts(): void
    {
        $projectRoot = dirname(__DIR__, 3);
        $offenders = [];

        foreach (['football', 'scripts'] as $dir) {
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator("$projectRoot/$dir", \FilesystemIterator::SKIP_DOTS),
            );
            foreach ($files as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                if (preg_match('/\bphpinfo\s*\(/i', (string) file_get_contents($file->getPathname()))) {
                    $offenders[] = substr($file->getPathname(), strlen($projectRoot) + 1);
                }
            }
        }

        $this->assertSame([], $offenders, 'phpinfo() discloses APP_SECRET and DB credentials; see security review C1');
    }
}
