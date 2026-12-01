<?php declare(strict_types=1);

namespace Yireo\Webp2\Test\Integration\Convertor;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Component\ComponentRegistrar;
use Yireo\NextGenImages\Exception\ConvertorException;
use Yireo\NextGenImages\Image\Image;
use Yireo\Webp2\Convertor\Convertor;
use Yireo\Webp2\Convertor\ConvertWrapper;
use Yireo\Webp2\Test\Integration\Common;

class MismatchedSourceTest extends Common
{
    private string $folder = '';

    protected function setUp(): void
    {
        parent::setUp();
        $mediaFolder = $this->_objectManager->get(DirectoryList::class)->getPath(DirectoryList::MEDIA);
        $this->folder = $mediaFolder . '/catalog/product/yireo_webp2_mismatch';
        if (!is_dir($this->folder)) {
            mkdir($this->folder, 0777, true);
        }
    }

    protected function tearDown(): void
    {
        foreach (glob($this->folder . '/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->folder);
        parent::tearDown();
    }

    /**
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/enabled 1
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/convert_images 1
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/target_directory same_as_source
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/hash 0
     * @magentoConfigFixture current_store yireo_webp2/settings/enabled 1
     */
    public function testIfWebpContentWithPngExtensionIsNotConverted()
    {
        $imagePath = $this->folder . '/flowers.png';
        copy($this->getModuleImagePath('flowers.jpg.webp'), $imagePath);

        try {
            $this->_objectManager->get(Convertor::class)
                ->convertImage(new Image($imagePath, '/media/catalog/product/yireo_webp2_mismatch/flowers.png'));
            $this->fail('Expected a ConvertorException for WebP content with a PNG extension');
        } catch (ConvertorException $exception) {
            $this->assertStringContainsString('has mimetype "image/webp"', $exception->getMessage());
        }

        $this->assertFileDoesNotExist($this->folder . '/flowers.png.webp');
    }

    /**
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/enabled 1
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/convert_images 1
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/target_directory same_as_source
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/hash 0
     * @magentoConfigFixture current_store yireo_webp2/settings/enabled 1
     */
    public function testIfSilentConversionFailureDoesNotReturnMissingWebpImage()
    {
        $imagePath = $this->folder . '/flowers.jpg';
        copy($this->getModuleImagePath('flowers.jpg'), $imagePath);

        $convertor = $this->_objectManager->create(Convertor::class, [
            'convertWrapper' => $this->createMock(ConvertWrapper::class),
        ]);

        try {
            $convertor->convertImage(new Image($imagePath, '/media/catalog/product/yireo_webp2_mismatch/flowers.jpg'));
            $this->fail('Expected a ConvertorException when no WebP image was written');
        } catch (ConvertorException $exception) {
            $this->assertStringContainsString('does not exist after conversion', $exception->getMessage());
        }

        $this->assertFileDoesNotExist($this->folder . '/flowers.jpg.webp');
    }

    private function getModuleImagePath(string $filename): string
    {
        $modulePath = $this->_objectManager->get(ComponentRegistrar::class)
            ->getPath(ComponentRegistrar::MODULE, 'Yireo_Webp2');

        return $modulePath . '/view/frontend/web/images/test/' . $filename;
    }
}
