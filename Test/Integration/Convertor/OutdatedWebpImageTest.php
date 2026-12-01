<?php declare(strict_types=1);

namespace Yireo\Webp2\Test\Integration\Convertor;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\NextGenImages\Exception\ConvertorException;
use Yireo\NextGenImages\Image\Image;
use Yireo\Webp2\Convertor\Convertor;
use Yireo\Webp2\Convertor\ConvertWrapper;

class OutdatedWebpImageTest extends TestCase
{
    private string $folder = '';

    protected function tearDown(): void
    {
        foreach (glob($this->folder . '/*') ?: [] as $file) {
            unlink($file);
        }

        if (is_dir($this->folder)) {
            rmdir($this->folder);
        }
    }

    /**
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/enabled 1
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/convert_images 1
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/target_directory same_as_source
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/hash 0
     * @magentoConfigFixture current_store yireo_webp2/settings/enabled 1
     * @magentoConfigFixture current_store yireo_webp2/settings/convertors gd
     */
    public function testIfOutdatedWebpImageIsNotServedWhenReconversionFails()
    {
        if (!function_exists('imagewebp')) {
            $this->markTestSkipped('GD does not support WebP');
        }

        $objectManager = Bootstrap::getObjectManager();
        $mediaFolder = $objectManager->get(DirectoryList::class)->getPath(DirectoryList::MEDIA);
        $this->folder = $mediaFolder . '/catalog/product/yireo_webp2_outdated_test';
        if (!is_dir($this->folder)) {
            mkdir($this->folder, 0777, true);
        }

        $modulePath = $objectManager->get(ComponentRegistrar::class)
            ->getPath(ComponentRegistrar::MODULE, 'Yireo_Webp2');
        $sourceImage = $modulePath . '/view/frontend/web/images/test/flowers.jpg';
        $imagePath = $this->folder . '/flowers.jpg';
        $webpPath = $this->folder . '/flowers.jpg.webp';
        $image = new Image($imagePath, '/media/catalog/product/yireo_webp2_outdated_test/flowers.jpg');
        $convertor = $objectManager->create(Convertor::class, [
            'convertWrapper' => $objectManager->create(ConvertWrapper::class),
        ]);

        copy($sourceImage, $imagePath);
        touch($imagePath, time() - 7200);
        $this->assertSame($webpPath, $convertor->convertImage($image)->getPath());
        $this->assertSame('image/webp', mime_content_type($webpPath));
        touch($webpPath, time() - 3600);

        file_put_contents($imagePath, "\xFF\xD8\xFF\xE0" . 'a replaced source image that can not be converted');
        touch($imagePath, time() - 60);
        clearstatcache();

        try {
            $convertor->convertImage($image);
            $this->fail('Expected a ConvertorException because the outdated WebP image should not be kept');
        } catch (ConvertorException $exception) {
            $this->assertStringContainsString('does not exist after conversion', $exception->getMessage());
        }

        $this->assertFileDoesNotExist($webpPath);

        copy($sourceImage, $imagePath);
        clearstatcache();
        $this->assertSame($webpPath, $convertor->convertImage($image)->getPath());
        $this->assertSame('image/webp', mime_content_type($webpPath));
    }
}
