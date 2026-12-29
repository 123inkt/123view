<?php
declare(strict_types=1);

namespace DR\Review\Tests\Functional\Controller\App;

use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Asset\Packages;

#[CoversNothing]
class AssetEntryTest extends WebTestCase
{
    public function testLoginPageAssets(): void
    {
        $client = self::createClient();
        $client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.login-registration-container');

        if (is_file(self::getContainer()->getParameter('kernel.project_dir') . '/public/build/entrypoints.json') === false) {
            self::assertSelectorNotExists('script[src^="/build/"]');
            self::assertSelectorNotExists('link[href^="/build/"]');

            return;
        }

        $assets = self::getContainer()->get(Packages::class);
        self::assertInstanceOf(Packages::class, $assets);
        self::assertSelectorExists('head link[rel="stylesheet"][href="' . $assets->getUrl('build/app.css') . '"]:not([media])');
        foreach (['dark', 'light'] as $theme) {
            $url = $assets->getUrl("build/app.$theme.css");
            self::assertSelectorExists('head link[href="' . $url . '"][media*="prefers-color-scheme: ' . $theme . '"]');
        }
        self::assertSelectorCount(1, 'head script[src="' . $assets->getUrl('build/app.js') . '"][type="module"]');
        self::assertSelectorExists('head script[src="' . $assets->getUrl('build/bs.theme.js') . '"]:not([type]):not([async]):not([defer])');
    }
}
