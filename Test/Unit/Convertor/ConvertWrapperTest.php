<?php declare(strict_types=1);

namespace Yireo\Webp2\Test\Unit\Convertor;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Yireo\Webp2\Config\Config;
use Yireo\Webp2\Convertor\ConvertWrapper;
use Yireo\Webp2\Exception\InvalidConvertorException;

class ConvertWrapperTest extends TestCase
{
    private string $tmpDir = '';

    private string $backupDir = '';

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/yireo-webp2-' . uniqid();
        $this->backupDir = sys_get_temp_dir() . '/yireo-webp2-var-tmp-' . uniqid();
        mkdir($this->tmpDir);
    }

    protected function tearDown(): void
    {
        foreach ([$this->tmpDir, $this->backupDir . '/yireo_webp2', $this->backupDir] as $folder) {
            if (!is_dir($folder)) {
                continue;
            }

            foreach (glob($folder . '/*') as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }

            rmdir($folder);
        }
    }

    private function getConvertWrapper(Config $config, ?LoggerInterface $logger = null): ConvertWrapper
    {
        $directoryList = $this->createMock(DirectoryList::class);
        $directoryList->method('getPath')->willReturnMap([[DirectoryList::TMP, $this->backupDir]]);

        return new ConvertWrapper(
            $config,
            $logger ?? $this->createMock(LoggerInterface::class),
            new FileDriver(),
            $directoryList
        );
    }

    public function testGetOptions()
    {
        $config = $this->createMock(Config::class);
        $config->method('getQualityLevel')->willReturn(75);
        $config->method('isAutoLimit')->willReturn(true);
        $config->method('getEncoding')->willReturn('lossless');

        $convertWrapper = $this->getConvertWrapper($config);
        $this->assertSame([
            'quality' => 75,
            'auto-limit' => true,
            'encoding' => 'lossless',
        ], $convertWrapper->getOptions());
    }

    public function testGetOptionsWithoutAutoLimit()
    {
        $config = $this->createMock(Config::class);
        $config->method('getQualityLevel')->willReturn(60);
        $config->method('isAutoLimit')->willReturn(false);
        $config->method('getEncoding')->willReturn('lossy');

        $options = $this->getConvertWrapper($config)->getOptions();
        $this->assertSame(60, $options['quality']);
        $this->assertFalse($options['auto-limit']);
        $this->assertArrayNotHasKey('max-quality', $options);
    }

    public function testConvertAppliesConfiguredQualityWithoutAutoLimit()
    {
        $source = $this->createJpegImage(100);
        $lowQualityDestination = $this->tmpDir . '/low.webp';
        $highQualityDestination = $this->tmpDir . '/high.webp';

        $this->getConvertWrapper($this->getGdConfig(10, false))->convert($source, $lowQualityDestination);
        $this->getConvertWrapper($this->getGdConfig(95, false))->convert($source, $highQualityDestination);

        $this->assertSame('image/webp', mime_content_type($lowQualityDestination));
        $this->assertSame('image/webp', mime_content_type($highQualityDestination));
        $this->assertLessThan(filesize($highQualityDestination), filesize($lowQualityDestination));
    }

    private function getGdConfig(int $quality, bool $autoLimit): Config
    {
        $config = $this->createMock(Config::class);
        $config->method('getQualityLevel')->willReturn($quality);
        $config->method('isAutoLimit')->willReturn($autoLimit);
        $config->method('getEncoding')->willReturn('lossy');
        $config->method('getConvertors')->willReturn(['gd']);

        return $config;
    }

    public function testGetOptionsThrowsExceptionOnInvalidEncoding()
    {
        $config = $this->createMock(Config::class);
        $config->method('getEncoding')->willThrowException(new InvalidConvertorException('Invalid encoding'));

        $convertWrapper = $this->getConvertWrapper($config);
        $this->expectException(InvalidConvertorException::class);
        $convertWrapper->getOptions();
    }

    public function testConvertTriesEveryConvertorAndLogsFailures()
    {
        $config = $this->createMock(Config::class);
        $config->method('getQualityLevel')->willReturn(80);
        $config->method('getEncoding')->willReturn('lossy');
        $config->method('getConvertors')->willReturn(['gd', 'imagick']);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->exactly(2))->method('debug');

        $convertWrapper = $this->getConvertWrapper($config, $logger);
        $convertWrapper->convert($this->tmpDir . '/non-existing.jpg', $this->tmpDir . '/non-existing.webp');
        $this->assertFileDoesNotExist($this->tmpDir . '/non-existing.webp');
    }

    public function testConvertKeepsExistingWebpImageWhenAllConvertorsFail()
    {
        $source = $this->tmpDir . '/source.jpg';
        $destination = $this->tmpDir . '/source.webp';
        file_put_contents($source, 'not an image');
        file_put_contents($destination, 'existing webp');

        $config = $this->createMock(Config::class);
        $config->method('getQualityLevel')->willReturn(80);
        $config->method('getEncoding')->willReturn('lossy');
        $config->method('getConvertors')->willReturn(['gd', 'wpc']);

        $convertWrapper = $this->getConvertWrapper($config);
        $convertWrapper->convert($source, $destination);

        $this->assertFileExists($destination);
        $this->assertSame('existing webp', file_get_contents($destination));
        $this->assertSame(['source.jpg', 'source.webp'], array_map('basename', glob($this->tmpDir . '/*')));
        $this->assertSame([], glob($this->backupDir . '/yireo_webp2/*'));
    }

    public function testConvertKeepsOriginalModificationTimeOfRestoredWebpImage()
    {
        $source = $this->tmpDir . '/source.jpg';
        $destination = $this->tmpDir . '/source.webp';
        file_put_contents($source, 'not an image');
        file_put_contents($destination, 'existing webp');
        $modificationTime = time() - 3600;
        touch($source, $modificationTime);
        touch($destination, $modificationTime);

        $this->getConvertWrapper($this->getFailingConfig())->convert($source, $destination);

        clearstatcache();
        $this->assertSame('existing webp', file_get_contents($destination));
        $this->assertSame($modificationTime, filemtime($destination));
        $this->assertSame([], glob($this->backupDir . '/yireo_webp2/*'));
    }

    public function testConvertDoesNotRestoreOutdatedWebpImageWhenAllConvertorsFail()
    {
        $source = $this->tmpDir . '/source.jpg';
        $destination = $this->tmpDir . '/source.webp';
        file_put_contents($source, 'not an image');
        file_put_contents($destination, 'outdated webp');
        touch($destination, time() - 3600);
        touch($source, time() - 60);

        $this->getConvertWrapper($this->getFailingConfig())->convert($source, $destination);

        $this->assertFileDoesNotExist($destination);
        $this->assertSame(['source.jpg'], array_map('basename', glob($this->tmpDir . '/*')));
        $this->assertSame([], glob($this->backupDir . '/yireo_webp2/*'));
    }

    public function testConvertRemovesOutdatedWebpImageWhenConvertorFailsBeforeRemovingIt()
    {
        $source = $this->tmpDir . '/source.jpg';
        $destination = $this->tmpDir . '/source.webp';
        file_put_contents($source, 'not an image');
        file_put_contents($destination, 'outdated webp');
        touch($destination, time() - 3600);
        touch($source, time() - 60);

        $config = $this->createMock(Config::class);
        $config->method('getQualityLevel')->willReturn(80);
        $config->method('getEncoding')->willReturn('lossy');
        $config->method('getConvertors')->willReturn(['foobar']);

        $this->getConvertWrapper($config)->convert($source, $destination);

        $this->assertFileDoesNotExist($destination);
        $this->assertSame([], glob($this->backupDir . '/yireo_webp2/*'));

        file_put_contents($destination, 'outdated webp');
        touch($destination, filemtime($source) - 1);
        $directoryList = $this->createMock(DirectoryList::class);
        $directoryList->method('getPath')->willReturn($source);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with($this->stringStartsWith('Unable to backup WebP image'));

        (new ConvertWrapper($config, $logger, new FileDriver(), $directoryList))->convert($source, $destination);

        $this->assertFileDoesNotExist($destination);
        $this->assertSame('not an image', file_get_contents($source));
    }

    public function testFailedBackupKeepsDestinationReplacedBeforeCleanup(): void
    {
        $source = $this->tmpDir . '/source.jpg';
        $destination = $this->tmpDir . '/source.webp';
        $replacement = $this->tmpDir . '/replacement.webp';
        $sourceTime = 1700000000;
        file_put_contents($source, 'source');
        touch($source, $sourceTime);
        file_put_contents($destination, 'outdated');
        touch($destination, $sourceTime - 1);
        file_put_contents($replacement, 'regenerated');
        touch($replacement, $sourceTime);

        $directoryList = $this->createStub(DirectoryList::class);
        $directoryList->method('getPath')->willReturn($source);
        $config = $this->createStub(Config::class);
        $config->method('getConvertors')->willReturn(['unknown']);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with($this->stringStartsWith('Unable to backup WebP image'));
        $logger->expects($this->once())->method('debug')->willReturnCallback(
            static function () use ($replacement, $destination): void {
                rename($replacement, $destination);
            }
        );

        (new ConvertWrapper($config, $logger, new FileDriver(), $directoryList))->convert($source, $destination);

        $this->assertFileExists($destination);
        $this->assertSame('regenerated', file_get_contents($destination));
        $this->assertSame($sourceTime, filemtime($destination));
    }

    public function testConvertDoesNotFailWhenBackupFolderIsNotWritable()
    {
        $source = $this->tmpDir . '/source.jpg';
        $destination = $this->tmpDir . '/source.webp';
        file_put_contents($source, 'not an image');
        file_put_contents($destination, 'existing webp');
        file_put_contents($this->backupDir, 'a file instead of a folder');

        $config = $this->createMock(Config::class);
        $config->method('getQualityLevel')->willReturn(80);
        $config->method('getEncoding')->willReturn('lossy');
        $config->method('getConvertors')->willReturn(['gd']);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')
            ->with($this->stringStartsWith('Unable to backup WebP image'));

        $this->getConvertWrapper($config, $logger)->convert($source, $destination);
        unlink($this->backupDir);

        $this->assertSame(['source.jpg'], array_map('basename', glob($this->tmpDir . '/*')));
    }

    public function testConvertCreatesWebpImageWithGd()
    {
        if (!function_exists('imagewebp') || !function_exists('imagejpeg')) {
            $this->markTestSkipped('GD does not support JPEG and WebP');
        }

        $source = $this->tmpDir . '/source.jpg';
        $destination = $this->tmpDir . '/source.webp';
        $gdImage = imagecreatetruecolor(20, 20);
        imagefill($gdImage, 0, 0, (int)imagecolorallocate($gdImage, 255, 0, 0));
        imagejpeg($gdImage, $source);

        $config = $this->createMock(Config::class);
        $config->method('getQualityLevel')->willReturn(80);
        $config->method('getEncoding')->willReturn('lossy');
        $config->method('getConvertors')->willReturn(['gd']);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('debug');

        $convertWrapper = $this->getConvertWrapper($config, $logger);
        $convertWrapper->convert($source, $destination);

        $this->assertFileExists($destination);
        $this->assertSame('image/webp', mime_content_type($destination));
    }

    public function testConvertStopsAtFirstWorkingConvertor()
    {
        $source = $this->createJpegImage();
        $destination = $this->tmpDir . '/source.webp';

        $config = $this->createMock(Config::class);
        $config->method('getQualityLevel')->willReturn(80);
        $config->method('getEncoding')->willReturn('lossy');
        $config->method('getConvertors')->willReturn(['foobar', 'gd', 'foobar']);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('debug');

        $this->getConvertWrapper($config, $logger)->convert($source, $destination);

        $this->assertSame('image/webp', mime_content_type($destination));
    }

    public function testConvertReplacesExistingWebpImageAndRemovesBackup()
    {
        $source = $this->createJpegImage();
        $destination = $this->tmpDir . '/source.webp';
        file_put_contents($destination, 'existing webp');

        $config = $this->createMock(Config::class);
        $config->method('getQualityLevel')->willReturn(80);
        $config->method('getEncoding')->willReturn('lossy');
        $config->method('getConvertors')->willReturn(['gd']);

        $this->getConvertWrapper($config)->convert($source, $destination);

        $this->assertSame('image/webp', mime_content_type($destination));
        $this->assertSame([], glob($this->backupDir . '/yireo_webp2/*'));
    }

    private function getFailingConfig(): Config
    {
        $config = $this->createMock(Config::class);
        $config->method('getQualityLevel')->willReturn(80);
        $config->method('getEncoding')->willReturn('lossy');
        $config->method('getConvertors')->willReturn(['gd', 'wpc']);

        return $config;
    }

    private function createJpegImage(int $quality = -1): string
    {
        if (!function_exists('imagewebp') || !function_exists('imagejpeg')) {
            $this->markTestSkipped('GD does not support JPEG and WebP');
        }

        $source = $this->tmpDir . '/source.jpg';
        $gdImage = imagecreatetruecolor(64, 64);
        imagefill($gdImage, 0, 0, (int)imagecolorallocate($gdImage, 0, 0, 255));
        for ($x = 0; $x < 64; $x++) {
            for ($y = 0; $y < 64; $y++) {
                $color = imagecolorallocate($gdImage, ($x * 37 + $y * 11) % 256, ($x * $y) % 256, ($x ^ $y) * 4 % 256);
                imagesetpixel($gdImage, $x, $y, (int)$color);
            }
        }

        imagejpeg($gdImage, $source, $quality);

        return $source;
    }
}
