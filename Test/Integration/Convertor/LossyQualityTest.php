<?php
declare(strict_types=1);

namespace Yireo\Webp2\Test\Integration\Convertor;

use Magento\Framework\Component\ComponentRegistrar;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\App\Config as TestScopeConfig;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use WebPConvert\Convert\Helpers\JpegQualityDetector;
use Yireo\Webp2\Config\Config;
use Yireo\Webp2\Convertor\ConvertWrapper;

class LossyQualityTest extends TestCase
{
    private string $folder;
    private string $fixtures;

    protected function setUp(): void
    {
        if (!function_exists('imagewebp')) {
            self::markTestSkipped('GD does not support WebP');
        }

        $this->folder = sys_get_temp_dir() . '/webp2-quality-' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($this->folder));
        $this->fixtures = Bootstrap::getObjectManager()->get(ComponentRegistrar::class)
            ->getPath(ComponentRegistrar::MODULE, 'Yireo_Webp2') . '/view/frontend/web/images/test/';
    }

    protected function tearDown(): void
    {
        if (isset($this->folder) && is_dir($this->folder)) {
            foreach (glob($this->folder . '/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($this->folder);
        }
    }

    public function testAutoLimitCapsJpegAtSourceQuality(): void
    {
        if (!function_exists('imagecreatefromjpeg') || !function_exists('imagejpeg')) {
            self::markTestSkipped('GD does not support JPEG decoding and encoding');
        }

        $source = $this->folder . '/low-quality.jpg';
        $image = imagecreatefromjpeg($this->fixtures . 'flowers.jpg');
        self::assertNotFalse($image);
        self::assertTrue(imagejpeg($image, $source, 25));
        $sourceQuality = JpegQualityDetector::detectQualityOfJpg($source);
        if ($sourceQuality === null) {
            self::markTestSkipped('No JPEG quality detector available for auto-limit');
        }

        self::assertGreaterThan(10, $sourceQuality);
        self::assertLessThan(90, $sourceQuality);
        $atSourceQuality = $this->encode($source, $sourceQuality, false);
        $highQuality = $this->encode($source, 90, false);
        self::assertGreaterThan(strlen($atSourceQuality), strlen($highQuality));
        self::assertSame($atSourceQuality, $this->encode($source, 90, true));
        $belowSourceQuality = $this->encode($source, 10, true);
        self::assertLessThan(strlen($atSourceQuality), strlen($belowSourceQuality));
        self::assertSame($belowSourceQuality, $this->encode($source, 10, false));
    }

    public function testPngHonorsQualityRegardlessOfAutoLimit(): void
    {
        if (!function_exists('imagecreatefrompng')) {
            self::markTestSkipped('GD does not support PNG decoding');
        }

        $source = $this->fixtures . 'transparent-dragon.png';
        $lowQuality = $this->encode($source, 25, false);
        $highQuality = $this->encode($source, 90, false);
        self::assertGreaterThan(strlen($lowQuality), strlen($highQuality));
        self::assertSame($lowQuality, $this->encode($source, 25, true));
        self::assertSame($highQuality, $this->encode($source, 90, true));
    }

    private function encode(string $source, int $quality, bool $autoLimit): string
    {
        $objectManager = Bootstrap::getObjectManager();
        $scopeConfig = $objectManager->create(TestScopeConfig::class);
        $store = $objectManager->get(StoreManagerInterface::class)->getStore()->getCode();
        $settings = [
            'quality_level' => $quality,
            'auto_limit' => (int)$autoLimit,
            'encoding' => 'lossy',
            'convertors' => 'gd',
        ];
        foreach ($settings as $key => $value) {
            $scopeConfig->setValue('yireo_webp2/settings/' . $key, $value, ScopeInterface::SCOPE_STORE, $store);
        }

        $config = $objectManager->create(Config::class, ['scopeConfig' => $scopeConfig]);
        $wrapper = $objectManager->create(ConvertWrapper::class, ['config' => $config]);
        $destination = $this->folder . '/' . $quality . '-' . (int)$autoLimit . '.webp';
        $wrapper->convert($source, $destination);
        self::assertFileExists($destination);
        self::assertSame('image/webp', mime_content_type($destination));
        $bytes = file_get_contents($destination);
        self::assertNotFalse($bytes);
        return $bytes;
    }
}
