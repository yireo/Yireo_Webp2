<?php declare(strict_types=1);

namespace Yireo\Webp2\Test\Integration\Convertor;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Component\ComponentRegistrar;
use Yireo\NextGenImages\Exception\ConvertorException;
use Yireo\NextGenImages\Image\Image;
use Yireo\Webp2\Convertor\Convertor;
use Yireo\Webp2\Convertor\ConvertWrapper;
use Yireo\Webp2\Test\Integration\Common;

class LargerWebpTest extends Common
{
    private string $folder = '';

    protected function setUp(): void
    {
        parent::setUp();
        $mediaFolder = $this->_objectManager->get(DirectoryList::class)->getPath(DirectoryList::MEDIA);
        $this->folder = $mediaFolder . '/wysiwyg/yireo_webp2_larger';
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
     * @magentoConfigFixture current_store yireo_webp2/settings/skip_larger_webp 1
     */
    public function testIfLargerWebpImageIsSkippedButKeptOnDisk()
    {
        $imagePath = $this->createSourceImage();
        $webpPath = $this->folder . '/flowers.jpg.webp';

        $convertWrapper = $this->getLargerConvertWrapper();
        $convertWrapper->expects($this->once())->method('convert');
        $convertor = $this->_objectManager->create(Convertor::class, ['convertWrapper' => $convertWrapper]);

        for ($i = 0; $i < 2; $i++) {
            try {
                $convertor->convertImage($this->getImage($imagePath));
                $this->fail('Expected a ConvertorException for a WebP image larger than the original');
            } catch (ConvertorException $exception) {
                $this->assertStringContainsString('is not smaller than the original image', $exception->getMessage());
            }

            clearstatcache();
            $this->assertFileExists($webpPath);
        }
    }

    /**
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/enabled 1
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/convert_images 1
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/target_directory same_as_source
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/hash 0
     * @magentoConfigFixture current_store yireo_webp2/settings/enabled 1
     * @magentoConfigFixture current_store yireo_webp2/settings/skip_larger_webp 0
     */
    public function testIfLargerWebpImageIsUsedWhenSizeCheckIsDisabled()
    {
        $imagePath = $this->createSourceImage();

        $convertor = $this->_objectManager->create(Convertor::class, [
            'convertWrapper' => $this->getLargerConvertWrapper(),
        ]);

        $webpImage = $convertor->convertImage($this->getImage($imagePath));
        $this->assertSame($this->folder . '/flowers.jpg.webp', $webpImage->getPath());
    }

    /**
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/enabled 1
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/convert_images 1
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/target_directory same_as_source
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/hash 0
     * @magentoConfigFixture current_store yireo_webp2/settings/enabled 1
     * @magentoConfigFixture current_store yireo_webp2/settings/skip_larger_webp 1
     */
    public function testIfSmallerWebpImageIsUsed()
    {
        $imagePath = $this->createSourceImage();

        $webpImage = $this->_objectManager->get(Convertor::class)->convertImage($this->getImage($imagePath));
        $this->assertSame($this->folder . '/flowers.jpg.webp', $webpImage->getPath());
        $this->assertLessThan(filesize($imagePath), filesize($webpImage->getPath()));
    }

    private function createSourceImage(): string
    {
        $imagePath = $this->folder . '/flowers.jpg';
        $modulePath = $this->_objectManager->get(ComponentRegistrar::class)
            ->getPath(ComponentRegistrar::MODULE, 'Yireo_Webp2');
        copy($modulePath . '/view/frontend/web/images/test/flowers.jpg', $imagePath);
        touch($imagePath, time() - 60);

        return $imagePath;
    }

    private function getImage(string $imagePath): Image
    {
        return new Image($imagePath, '/media/wysiwyg/yireo_webp2_larger/' . basename($imagePath));
    }

    /**
     * @return ConvertWrapper&\PHPUnit\Framework\MockObject\MockObject
     */
    private function getLargerConvertWrapper(): ConvertWrapper
    {
        $convertWrapper = $this->createMock(ConvertWrapper::class);
        $convertWrapper->method('convert')->willReturnCallback(function (string $source, string $target) {
            file_put_contents($target, file_get_contents($source) . str_repeat('0', 1024));
        });

        return $convertWrapper;
    }
}
