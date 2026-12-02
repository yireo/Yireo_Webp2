<?php declare(strict_types=1);

namespace Yireo\Webp2\Test\Integration\Convertor;

use DOMDocument;
use DOMXPath;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\NextGenImages\Convertor\ConvertorListing;
use Yireo\NextGenImages\Image\ImageCollector;
use Yireo\NextGenImages\Util\HtmlReplacer;
use Yireo\Webp2\Config\Config as WebpConfig;
use Yireo\Webp2\Convertor\Convertor;
use Yireo\Webp2\Convertor\ConvertWrapper;

class RenderedJpegFallbackTest extends TestCase
{
    #[AppArea('frontend')]
    #[Config('yireo_nextgenimages/settings/enabled', '1')]
    #[Config('yireo_nextgenimages/settings/convert_images', '1')]
    #[Config('yireo_nextgenimages/settings/target_directory', 'same_as_source')]
    #[Config('yireo_nextgenimages/settings/hash', '0')]
    #[Config('yireo_webp2/settings/enabled', '1')]
    public function testCategoryImageKeepsJpegWhenStaleWebpCannotBeRegenerated(): void
    {
        $om = Bootstrap::getObjectManager();
        $url = '/media/catalog/product/cache/webp2_' . bin2hex(random_bytes(8)) . '/flowers.jpg';
        $source = $om->get(DirectoryList::class)->getRoot() . '/pub' . $url;
        $target = $source . '.webp';
        $module = $om->get(ComponentRegistrar::class)->getPath(ComponentRegistrar::MODULE, 'Yireo_Webp2');

        self::assertTrue(mkdir(dirname($source), 0777, true));
        try {
            $fixtures = $module . '/view/frontend/web/images/test/';
            self::assertTrue(copy($fixtures . 'goku.jpg', $source));
            self::assertTrue(copy($fixtures . 'flowers.jpg.webp', $target));
            self::assertTrue(touch($target, time() - 3600));
            clearstatcache();

            $config = $this->createMock(WebpConfig::class);
            $config->expects(self::once())->method('getConvertors')->willReturn(['unavailable-test-encoder']);
            $wrapper = $om->create(ConvertWrapper::class, ['config' => $config]);
            $convertor = $om->create(Convertor::class, ['convertWrapper' => $wrapper]);
            $collector = $om->create(ImageCollector::class, [
                'convertorListing' => new ConvertorListing([$convertor]),
            ]);
            $renderer = $om->create(HtmlReplacer::class, ['imageCollector' => $collector]);
            $html = '<img src="' . $url . '" alt="Category product">';

            $document = new DOMDocument();
            self::assertTrue($document->loadHTML($renderer->replace($html), LIBXML_NOERROR | LIBXML_NOWARNING));
            $xpath = new DOMXPath($document);
            self::assertSame($url, $xpath->evaluate('string(//img/@src)'));
            foreach ($xpath->query('//@src | //@srcset') as $attribute) {
                self::assertStringNotContainsString($url . '.webp', $attribute->nodeValue);
            }
            self::assertFileDoesNotExist($target);
        } finally {
            foreach ([$source, $target] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
            rmdir(dirname($source));
        }
    }
}
