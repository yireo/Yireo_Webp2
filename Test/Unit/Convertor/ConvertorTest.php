<?php declare(strict_types=1);

namespace Yireo\Webp2\Test\Unit\Convertor;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Magento\Framework\Filesystem\Driver\File\Mime;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Phrase;
use Magento\Framework\View\Asset\File\NotFoundException;
use Magento\RemoteStorage\Model\Config as RemoteStorageConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use WebPConvert\Convert\Exceptions\ConversionFailed\InvalidInput\InvalidImageTypeException;
use WebPConvert\Convert\Exceptions\ConversionFailedException;
use Yireo\NextGenImages\Exception\ConvertorException;
use Yireo\NextGenImages\Image\TargetImageFactory;
use Yireo\NextGenImages\Util\File;
use Yireo\NextGenImages\Util\UrlConvertor;
use Yireo\NextGenImages\Image\Image;
use Yireo\NextGenImages\Image\ImageFactory;
use Yireo\Webp2\Config\Config;
use Yireo\Webp2\Convertor\Convertor;
use Yireo\Webp2\Convertor\ConvertWrapper;
use Yireo\Webp2\Exception\InvalidConvertorException;

class ConvertorTest extends TestCase
{
    /**
     * Test for Yireo\Webp2\Convertor\Convertor::getImage
     */
    public function testGetImage()
    {
        $config = $this->createMock(Config::class);
        $config->method('enabled')->willReturn(true);
        $convertor = $this->getConvertor($config);

        $this->expectException(ConvertorException::class);
        $image = new Image('/tmp/pub/test/foobar.jpg', '/test/foobar.jpg');
        $this->assertEquals('/test/foobar.webp', $convertor->convertImage($image));
    }

    /**
     * Test for Yireo\Webp2\Convertor\Convertor::convertImage
     */
    public function testConvert()
    {
        $convertor = $this->getConvertor();
        $this->expectException(ConvertorException::class);
        $image = new Image('/tmp/pub/test/foobar.jpg', '/test/foobar.jpg');
        $convertor->convertImage($image);
    }

    public function testConvertImageThrowsExceptionWhenDisabled()
    {
        $config = $this->getConfigMock(false);
        $convertWrapper = $this->createMock(ConvertWrapper::class);
        $convertWrapper->expects($this->never())->method('convert');
        $convertor = $this->getConvertor($config, null, $convertWrapper);

        $this->expectException(ConvertorException::class);
        $this->expectExceptionMessage('WebP conversion is not enabled');
        $convertor->convertImage(new Image('/tmp/pub/test/foobar.jpg', '/test/foobar.jpg'));
    }

    /**
     * @dataProvider getUnsupportedImages
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('getUnsupportedImages')]
    public function testConvertImageThrowsExceptionOnUnsupportedMimetype(string $path, string $mimetype)
    {
        $convertor = $this->getConvertor($this->getConfigMock());

        $this->expectException(ConvertorException::class);
        $this->expectExceptionMessage('The mimetype "' . $mimetype . '" is not supported');
        $convertor->convertImage(new Image($path, '/test/' . basename($path)));
    }

    public static function getUnsupportedImages(): array
    {
        return [
            ['/tmp/pub/test/foobar.gif', 'image/gif'],
            ['/tmp/pub/test/foobar.webp', 'image/webp'],
        ];
    }

    public function testConvertImageThrowsExceptionWhenSourceDoesNotExist()
    {
        $imageFile = $this->createMock(File::class);
        $imageFile->method('fileExists')->willReturn(false);
        $convertor = $this->getConvertor($this->getConfigMock(), $imageFile);

        $this->expectException(ConvertorException::class);
        $this->expectExceptionMessage('Source cached image does not exists: /tmp/pub/test/foobar.jpg');
        $convertor->convertImage(new Image('/tmp/pub/test/foobar.jpg', '/test/foobar.jpg'));
    }

    public function testConvertImageSkipsConversionWhenNotNeeded()
    {
        $imageFile = $this->createMock(File::class);
        $imageFile->method('fileExists')->willReturn(true);
        $imageFile->method('needsConversion')->willReturn(false);
        $convertWrapper = $this->createMock(ConvertWrapper::class);
        $convertWrapper->expects($this->never())->method('convert');
        $imageFactory = $this->createMock(ImageFactory::class);
        $imageFactory->expects($this->never())->method('createFromUrl');

        $convertor = $this->getConvertor($this->getConfigMock(), $imageFile, $convertWrapper, null, $imageFactory);
        $webpImage = $convertor->convertImage(new Image('/tmp/pub/test/foobar.jpg', '/test/foobar.jpg'));

        $this->assertSame('/tmp/pub/test/foobar.webp', $webpImage->getPath());
        $this->assertSame('/test/foobar.webp', $webpImage->getUrl());
        $this->assertNull($webpImage->getSrcSet());
    }

    public function testConvertImageCallsConvertWrapperWithSourceAndTargetPath()
    {
        $imageFile = $this->createMock(File::class);
        $imageFile->method('fileExists')->willReturn(true);
        $imageFile->method('needsConversion')->willReturn(true);
        $convertWrapper = $this->createMock(ConvertWrapper::class);
        $convertWrapper->expects($this->once())
            ->method('convert')
            ->with('/tmp/pub/test/foobar.jpg', '/tmp/pub/test/foobar.webp');

        $convertor = $this->getConvertor($this->getConfigMock(), $imageFile, $convertWrapper);
        $webpImage = $convertor->convertImage(new Image('/tmp/pub/test/foobar.jpg', '/test/foobar.jpg'));
        $this->assertSame('/test/foobar.webp', $webpImage->getUrl());
    }

    public function testConvertImageThrowsExceptionWhenImageCreationIsNotAllowed()
    {
        $imageFile = $this->createMock(File::class);
        $imageFile->method('fileExists')->willReturn(true);
        $imageFile->method('needsConversion')->willReturn(true);
        $convertWrapper = $this->createMock(ConvertWrapper::class);
        $convertWrapper->expects($this->never())->method('convert');

        $convertor = $this->getConvertor($this->getConfigMock(true, false), $imageFile, $convertWrapper);

        $this->expectException(ConvertorException::class);
        $this->expectExceptionMessage('WebP conversion is not enabled');
        $convertor->convertImage(new Image('/tmp/pub/test/foobar.jpg', '/test/foobar.jpg'));
    }

    public function testConvertImageThrowsExceptionWhenInvalidImageLeavesNoTarget()
    {
        $imageFile = $this->createMock(File::class);
        $imageFile->method('fileExists')->willReturnCallback(function (string $path) {
            return $path === '/tmp/pub/test/foobar.jpg';
        });
        $imageFile->method('needsConversion')->willReturn(true);
        $convertWrapper = $this->createMock(ConvertWrapper::class);
        $convertWrapper->method('convert')->willThrowException(new InvalidImageTypeException('Invalid'));

        $convertor = $this->getConvertor($this->getConfigMock(), $imageFile, $convertWrapper);

        $this->expectException(ConvertorException::class);
        $this->expectExceptionMessage('WebP path "/tmp/pub/test/foobar.webp" does not exist after conversion');
        $convertor->convertImage(new Image('/tmp/pub/test/foobar.jpg', '/test/foobar.jpg'));
    }

    public function testConvertImageThrowsExceptionWhenAllConvertorsFailSilently()
    {
        $imageFile = $this->createMock(File::class);
        $imageFile->method('fileExists')->willReturnCallback(function (string $path) {
            return $path === '/tmp/pub/test/foobar.jpg';
        });
        $imageFile->method('needsConversion')->willReturn(true);
        $convertWrapper = $this->createMock(ConvertWrapper::class);
        $convertWrapper->expects($this->once())->method('convert');

        $convertor = $this->getConvertor($this->getConfigMock(), $imageFile, $convertWrapper);

        $this->expectException(ConvertorException::class);
        $this->expectExceptionMessage('WebP path "/tmp/pub/test/foobar.webp" does not exist after conversion');
        $convertor->convertImage(new Image('/tmp/pub/test/foobar.jpg', '/test/foobar.jpg'));
    }

    public function testConvertImageReturnsImageWhenInvalidImageStillHasTarget()
    {
        $imageFile = $this->createMock(File::class);
        $imageFile->method('fileExists')->willReturn(true);
        $imageFile->method('needsConversion')->willReturn(true);
        $convertWrapper = $this->createMock(ConvertWrapper::class);
        $convertWrapper->method('convert')->willThrowException(new InvalidImageTypeException('Invalid'));

        $convertor = $this->getConvertor($this->getConfigMock(), $imageFile, $convertWrapper);
        $webpImage = $convertor->convertImage(new Image('/tmp/pub/test/foobar.jpg', '/test/foobar.jpg'));
        $this->assertSame('/tmp/pub/test/foobar.webp', $webpImage->getPath());
    }

    /**
     * @dataProvider getConversionExceptions
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('getConversionExceptions')]
    public function testConvertImageWrapsConversionExceptions(string $exceptionClass)
    {
        $imageFile = $this->createMock(File::class);
        $imageFile->method('fileExists')->willReturn(true);
        $imageFile->method('needsConversion')->willReturn(true);
        $convertWrapper = $this->createMock(ConvertWrapper::class);
        $convertWrapper->method('convert')->willThrowException(new $exceptionClass('Something failed'));

        $convertor = $this->getConvertor($this->getConfigMock(), $imageFile, $convertWrapper);

        $this->expectException(ConvertorException::class);
        $this->expectExceptionMessage('/tmp/pub/test/foobar.webp: Something failed');
        $convertor->convertImage(new Image('/tmp/pub/test/foobar.jpg', '/test/foobar.jpg'));
    }

    public static function getConversionExceptions(): array
    {
        return [
            [ConversionFailedException::class],
            [InvalidConvertorException::class],
        ];
    }

    /**
     * Test for Yireo\Webp2\Convertor\Convertor::convertImage
     */
    public function testItWillConvertSrcSetIfFound()
    {
        $givenSrcSet = '/test/foobar-small.jpg 500w, /test/foobar-medium.jpg 800w, /test/foobar-default.jpg';
        $expectedSrcSet  = '/test/foobar-small.webp 500w, /test/foobar-medium.webp 800w, /test/foobar-default.webp ';

        $config = $this->createMock(Config::class);
        $config->method('enabled')->willReturn(true);
        $config->method('allowImageCreation')->willReturn(true);
        $imageFile = $this->createMock(File::class);
        $imageFile->method('fileExists')->willReturn(true);
        $imageFile->method('needsConversion')->willReturn(true);

        $webpImageFile = $this->createMock(Image::class);
        $webpImageFile->method('getPath')->willReturn('/tmp/pub/test/foobar.webp');
        $webpImageFile->method('getUrl')->willReturnOnConsecutiveCalls(
            '/test/foobar-small.webp',
            '/test/foobar-medium.webp',
            '/test/foobar-default.webp',
        );
        $webpImageFile->expects($this->once())
            ->method('setSrcSet')
            ->with($expectedSrcSet);
        $convertWrapper = $this->createMock(ConvertWrapper::class);
        $targetImageFactory = $this->createMock(TargetImageFactory::class);
        $targetImageFactory->method('create')->willReturn($webpImageFile);
        $imageFactory = $this->createMock(ImageFactory::class);
        $imageFactory->method('createFromUrl')->willReturnCallback(function (string $url) {
            return new Image('/tmp/pub' . $url, $url);
        });

        $convertor = new Convertor(
            $config,
            $imageFile,
            $convertWrapper,
            $targetImageFactory,
            $imageFactory,
            $this->getDirectoryList(),
            $this->createMock(FileDriver::class),
            $this->getMimeMock(),
            $this->getRemoteStorageConfigMock(false)
        );

        $image = new Image('/tmp/pub/test/foobar.jpg', '/test/foobar.jpg', $givenSrcSet);
        $convertor->convertImage($image);
    }

    public function testItWillConvertEachSrcSetImage()
    {
        $imageFile = $this->createMock(File::class);
        $imageFile->method('fileExists')->willReturn(true);
        $imageFile->method('needsConversion')->willReturn(true);

        $imageFactory = $this->createMock(ImageFactory::class);
        $imageFactory->expects($this->exactly(2))
            ->method('createFromUrl')
            ->willReturnCallback(function (string $url) {
                return new Image('/tmp/pub' . $url, $url);
            });

        $convertedPaths = [];
        $convertWrapper = $this->createMock(ConvertWrapper::class);
        $convertWrapper->method('convert')->willReturnCallback(
            function (string $source, string $target) use (&$convertedPaths) {
                $convertedPaths[] = $target;
            }
        );

        $convertor = $this->getConvertor($this->getConfigMock(), $imageFile, $convertWrapper, null, $imageFactory);
        $image = new Image('/tmp/pub/test/foobar.jpg', '/test/foobar.jpg', '/test/foobar.jpg, /test/foobar-2x.png 2x');
        $webpImage = $convertor->convertImage($image);

        $this->assertSame('/test/foobar.webp , /test/foobar-2x.webp 2x', $webpImage->getSrcSet());
        $this->assertSame([
            '/tmp/pub/test/foobar.webp',
            '/tmp/pub/test/foobar.webp',
            '/tmp/pub/test/foobar-2x.webp',
        ], $convertedPaths);
    }

    public function testItWillPreserveImageResizeQueryParameters()
    {
        $urlConvertor = $this->createMock(UrlConvertor::class);
        $urlConvertor->method('getFilenameFromUrl')->willReturnCallback(fn (string $url) => '/tmp/pub' . $url);
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->method('create')->willReturnCallback(
            fn (string $class, array $arguments) => new Image(...$arguments)
        );
        $imageFactory = new ImageFactory($objectManager, $urlConvertor);

        $convertedPaths = [];
        $convertWrapper = $this->createMock(ConvertWrapper::class);
        $convertWrapper->method('convert')->willReturnCallback(
            function (string $source, string $target) use (&$convertedPaths) {
                $convertedPaths[] = $source . ' > ' . $target;
            }
        );

        $convertor = $this->getConvertor(
            $this->getConfigMock(),
            $this->getImageFileMock(),
            $convertWrapper,
            null,
            $imageFactory
        );

        $image = $imageFactory->createFromUrl([
            '1x' => '/media/catalog/product/a.jpg?width=320&height=320&store=default&image-type=small_image',
            '2x' => '/media/catalog/product/a.jpg?width=640&height=640&store=default&image-type=small_image',
        ]);
        $webpImage = $convertor->convertImage($image);

        $this->assertSame('/tmp/pub/media/catalog/product/a.webp', $webpImage->getPath());
        $this->assertSame(
            '/media/catalog/product/a.webp?width=320&height=320&store=default&image-type=small_image',
            $webpImage->getUrl()
        );
        $this->assertSame(
            '/media/catalog/product/a.webp?width=320&height=320&store=default&image-type=small_image 1x, '
            . '/media/catalog/product/a.webp?width=640&height=640&store=default&image-type=small_image 2x',
            $webpImage->getSrcSet()
        );
        $this->assertSame(
            array_fill(0, 3, '/tmp/pub/media/catalog/product/a.jpg > /tmp/pub/media/catalog/product/a.webp'),
            $convertedPaths
        );
    }

    public function testItWillNotConvertSrcSetImageWithUnsupportedMimetype()
    {
        $imageFile = $this->createMock(File::class);
        $imageFile->method('fileExists')->willReturn(true);
        $imageFile->method('needsConversion')->willReturn(true);

        $imageFactory = $this->createMock(ImageFactory::class);
        $imageFactory->method('createFromUrl')->willReturnCallback(function (string $url) {
            return new Image('/tmp/pub' . $url, $url);
        });

        $convertWrapper = $this->createMock(ConvertWrapper::class);
        $convertWrapper->expects($this->once())->method('convert');

        $convertor = $this->getConvertor($this->getConfigMock(), $imageFile, $convertWrapper, null, $imageFactory);
        $image = new Image('/tmp/pub/test/foobar.jpg', '/test/foobar.jpg', '/test/foobar.gif 2x');

        $this->expectException(ConvertorException::class);
        $this->expectExceptionMessage('The mimetype "image/gif" is not supported');
        $convertor->convertImage($image);
    }

    public function testItWillNotConvertSrcSetWhenEmpty()
    {
        $imageFile = $this->createMock(File::class);
        $imageFile->method('fileExists')->willReturn(true);
        $imageFile->method('needsConversion')->willReturn(true);
        $imageFactory = $this->createMock(ImageFactory::class);
        $imageFactory->expects($this->never())->method('createFromUrl');

        $convertor = $this->getConvertor($this->getConfigMock(), $imageFile, null, null, $imageFactory);

        $webpImage = $convertor->convertImage(new Image('/tmp/pub/test/foobar.jpg', '/test/foobar.jpg'));
        $this->assertNull($webpImage->getSrcSet());

        $webpImage = $convertor->convertImage(new Image('/tmp/pub/test/foobar.jpg', '/test/foobar.jpg', ''));
        $this->assertNull($webpImage->getSrcSet());
    }

    /**
     * @dataProvider getMaliciousDescriptors
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('getMaliciousDescriptors')]
    public function testItWillDropInvalidSrcSetDescriptors(string $srcSet, string $expectedSrcSet)
    {
        $imageFile = $this->createMock(File::class);
        $imageFile->method('fileExists')->willReturn(true);
        $imageFile->method('needsConversion')->willReturn(true);

        $imageFactory = $this->createMock(ImageFactory::class);
        $imageFactory->method('createFromUrl')->willReturnCallback(function (string $url) {
            return new Image('/tmp/pub' . $url, $url);
        });

        $convertor = $this->getConvertor($this->getConfigMock(), $imageFile, null, null, $imageFactory);
        $image = new Image('/tmp/pub/test/foobar.jpg', '/test/foobar.jpg', $srcSet);

        $this->assertSame($expectedSrcSet, $convertor->convertImage($image)->getSrcSet());
    }

    public static function getMaliciousDescriptors(): array
    {
        return [
            'attribute breakout' => ['/test/a.jpg 1x"onerror="alert(1)', '/test/a.webp '],
            'tag breakout' => ['/test/a.jpg 2x"><script>alert(1)</script>', '/test/a.webp '],
            'valid width' => ['/test/a.jpg 640w', '/test/a.webp 640w'],
            'valid density' => ['/test/a.jpg 1.5x', '/test/a.webp 1.5x'],
        ];
    }

    /**
     * @dataProvider getDisallowedPaths
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('getDisallowedPaths')]
    public function testConvertImageRejectsDisallowedPaths(string $path, string $expectedMessage)
    {
        $imageFile = $this->createMock(File::class);
        $imageFile->method('fileExists')->willReturn(true);
        $imageFile->method('needsConversion')->willReturn(true);
        $convertWrapper = $this->createMock(ConvertWrapper::class);
        $convertWrapper->expects($this->never())->method('convert');

        $convertor = $this->getConvertor($this->getConfigMock(), $imageFile, $convertWrapper);

        $this->expectException(ConvertorException::class);
        $this->expectExceptionMessage($expectedMessage);
        $convertor->convertImage(new Image($path, '/foobar.jpg'));
    }

    public static function getDisallowedPaths(): array
    {
        return [
            'traversal out of pub' => ['/tmp/pub/../../etc/foobar.jpg', 'is outside of the media and static folders'],
            'traversal via media' => ['/tmp/pub/media/../../app/foobar.jpg', 'is outside of the media and static folders'],
            'outside pub' => ['/var/www/app/etc/foobar.png', 'is outside of the media and static folders'],
            'customer media' => ['/tmp/pub/media/customer/a/b/foobar.jpg', 'is inside a protected media folder'],
            'customer address media' => ['/tmp/pub/media/customer_address/foobar.jpg', 'is inside a protected media folder'],
            'custom options media' => ['/tmp/pub/media/custom_options/quote/foobar.jpg', 'is inside a protected media folder'],
            'downloadable media' => ['/tmp/pub/media/downloadable/files/foobar.jpg', 'is inside a protected media folder'],
            'import media' => ['/tmp/pub/media/import/foobar.jpg', 'is inside a protected media folder'],
            'traversal into customer media' => ['/tmp/pub/media/catalog/../customer/foobar.jpg', 'is inside a protected media folder'],
        ];
    }

    public function testConvertImageAllowsMediaAndStaticPaths()
    {
        $imageFile = $this->createMock(File::class);
        $imageFile->method('fileExists')->willReturn(true);
        $imageFile->method('needsConversion')->willReturn(true);
        $convertWrapper = $this->createMock(ConvertWrapper::class);
        $convertWrapper->expects($this->exactly(3))->method('convert');

        $convertor = $this->getConvertor($this->getConfigMock(), $imageFile, $convertWrapper);
        $convertor->convertImage(new Image('/tmp/pub/media/catalog/product/foobar.jpg', '/foobar.jpg'));
        $convertor->convertImage(new Image('/tmp/pub/media/customer-images/foobar.jpg', '/foobar.jpg'));
        $convertor->convertImage(new Image('/tmp/pub/static/frontend/Magento/luma/foobar.png', '/foobar.png'));
    }

    /**
     * With remote storage, Yireo_NextGenImages converts a local copy of the image in var/tmp
     */
    public function testConvertImageAllowsTmpCopiesOfMediaAndStaticPathsWithRemoteStorage()
    {
        $imageFile = $this->createMock(File::class);
        $imageFile->method('fileExists')->willReturn(true);
        $imageFile->method('needsConversion')->willReturn(true);
        $convertWrapper = $this->createMock(ConvertWrapper::class);
        $convertWrapper->expects($this->exactly(4))->method('convert');

        $convertor = $this->getConvertor(
            $this->getConfigMock(),
            $imageFile,
            $convertWrapper,
            remoteStorageConfig: $this->getRemoteStorageConfigMock(true)
        );
        $convertor->convertImage(new Image('/tmp/var/tmp/media/catalog/product/foobar.jpg', '/foobar.jpg'));
        $convertor->convertImage(new Image('/tmp/var/tmp/pub/media/catalog/product/cache/a/foobar.jpg', '/foobar.jpg'));
        $convertor->convertImage(new Image('/tmp/var/tmp/static/frontend/Magento/luma/foobar.png', '/foobar.png'));
        $convertor->convertImage(new Image('/tmp/var/tmp/pub/static/frontend/Magento/luma/foobar.png', '/foobar.png'));
    }

    /**
     * @dataProvider getDisallowedTmpPaths
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('getDisallowedTmpPaths')]
    public function testConvertImageRejectsDisallowedTmpPathsWithRemoteStorage(string $path, string $expectedMessage)
    {
        $imageFile = $this->createMock(File::class);
        $imageFile->method('fileExists')->willReturn(true);
        $imageFile->method('needsConversion')->willReturn(true);
        $convertWrapper = $this->createMock(ConvertWrapper::class);
        $convertWrapper->expects($this->never())->method('convert');

        $convertor = $this->getConvertor(
            $this->getConfigMock(),
            $imageFile,
            $convertWrapper,
            remoteStorageConfig: $this->getRemoteStorageConfigMock(true)
        );

        $this->expectException(ConvertorException::class);
        $this->expectExceptionMessage($expectedMessage);
        $convertor->convertImage(new Image($path, '/foobar.jpg'));
    }

    public static function getDisallowedTmpPaths(): array
    {
        return [
            'customer media' => ['/tmp/var/tmp/media/customer/a/b/foobar.jpg', 'is inside a protected media folder'],
            'customer media below pub' => ['/tmp/var/tmp/pub/media/customer/a/b/foobar.jpg', 'is inside a protected media folder'],
            'downloadable media' => ['/tmp/var/tmp/media/downloadable/files/foobar.jpg', 'is inside a protected media folder'],
            'downloadable media below pub' => ['/tmp/var/tmp/pub/media/downloadable/files/foobar.jpg', 'is inside a protected media folder'],
            'import media' => ['/tmp/var/tmp/media/import/foobar.jpg', 'is inside a protected media folder'],
            'traversal into customer media' => ['/tmp/var/tmp/media/catalog/../customer/foobar.jpg', 'is inside a protected media folder'],
            'tmp root' => ['/tmp/var/tmp/foobar.jpg', 'is outside of the media and static folders'],
            'outside pub' => ['/tmp/var/tmp/app/etc/foobar.jpg', 'is outside of the media and static folders'],
            'traversal out of pub' => ['/tmp/var/tmp/pub/../app/etc/foobar.jpg', 'is outside of the media and static folders'],
            'traversal out of tmp' => ['/tmp/var/tmp/media/../../../app/etc/foobar.jpg', 'is outside of the media and static folders'],
        ];
    }

    public function testConvertImageRejectsTmpPathsWithoutRemoteStorage()
    {
        $imageFile = $this->createMock(File::class);
        $imageFile->method('fileExists')->willReturn(true);
        $imageFile->method('needsConversion')->willReturn(true);
        $convertWrapper = $this->createMock(ConvertWrapper::class);
        $convertWrapper->expects($this->never())->method('convert');

        $convertor = $this->getConvertor(
            $this->getConfigMock(),
            $imageFile,
            $convertWrapper,
            remoteStorageConfig: $this->getRemoteStorageConfigMock(false)
        );

        $this->expectException(ConvertorException::class);
        $this->expectExceptionMessage('is outside of the media and static folders');
        $convertor->convertImage(new Image('/tmp/var/tmp/media/catalog/product/foobar.jpg', '/foobar.jpg'));
    }

    public function testConvertImageDoesNotCheckRemoteStorageForPathsOutsideTmp()
    {
        $imageFile = $this->createMock(File::class);
        $imageFile->method('fileExists')->willReturn(true);
        $imageFile->method('needsConversion')->willReturn(true);
        $remoteStorageConfig = $this->createMock(RemoteStorageConfig::class);
        $remoteStorageConfig->expects($this->never())->method('isEnabled');

        $convertor = $this->getConvertor($this->getConfigMock(), $imageFile, remoteStorageConfig: $remoteStorageConfig);
        $convertor->convertImage(new Image('/tmp/pub/media/catalog/product/foobar.jpg', '/foobar.jpg'));

        $this->expectException(ConvertorException::class);
        $this->expectExceptionMessage('is outside of the media and static folders');
        $convertor->convertImage(new Image('/var/www/app/etc/foobar.png', '/foobar.png'));
    }

    public function testConvertImageAllowsTmpCopyInSymlinkedTmpFolderWithRemoteStorage()
    {
        $fileDriver = $this->getFileDriverWithRealPaths(['/tmp/var/tmp' => '/mnt/shared/tmp']);
        $convertWrapper = $this->createMock(ConvertWrapper::class);
        $convertWrapper->expects($this->once())
            ->method('convert')
            ->with(
                '/tmp/var/tmp/media/catalog/product/foobar.jpg',
                '/tmp/var/tmp/media/catalog/product/foobar.webp'
            );

        $convertor = $this->getConvertor(
            $this->getConfigMock(),
            $this->getImageFileMock(),
            $convertWrapper,
            fileDriver: $fileDriver,
            remoteStorageConfig: $this->getRemoteStorageConfigMock(true)
        );

        $convertor->convertImage(new Image('/tmp/var/tmp/media/catalog/product/foobar.jpg', '/foobar.jpg'));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('getSymlinkedTmpPaths')]
    public function testConvertImageRejectsSymlinkedTmpFoldersWithRemoteStorage(
        string $symlinkTarget,
        string $expectedMessage
    ) {
        $fileDriver = $this->getFileDriverWithRealPaths(['/tmp/var/tmp/media/catalog/link' => $symlinkTarget]);
        $convertWrapper = $this->createMock(ConvertWrapper::class);
        $convertWrapper->expects($this->never())->method('convert');

        $convertor = $this->getConvertor(
            $this->getConfigMock(),
            $this->getImageFileMock(),
            $convertWrapper,
            fileDriver: $fileDriver,
            remoteStorageConfig: $this->getRemoteStorageConfigMock(true)
        );

        $this->expectException(ConvertorException::class);
        $this->expectExceptionMessage($expectedMessage);
        $convertor->convertImage(new Image('/tmp/var/tmp/media/catalog/link/foobar.jpg', '/foobar.jpg'));
    }

    public static function getSymlinkedTmpPaths(): array
    {
        return [
            'symlink outside of pub' => ['/etc', 'is outside of the media and static folders'],
            'symlink into customer media' => ['/tmp/pub/media/customer', 'is inside a protected media folder'],
            'symlink into tmp copy of customer media' => [
                '/tmp/var/tmp/media/customer',
                'is inside a protected media folder'
            ],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('getTmpPathsWithCustomMediaFolder')]
    public function testConvertImageMapsTmpCopiesToCustomMediaFolderWithRemoteStorage(
        string $path,
        ?string $expectedMessage
    ) {
        $directoryList = $this->createMock(DirectoryList::class);
        $directoryList->method('getRoot')->willReturn('/tmp');
        $directoryList->method('getPath')->willReturnMap([
            [DirectoryList::PUB, '/tmp/pub'],
            [DirectoryList::MEDIA, '/srv/media'],
            [DirectoryList::STATIC_VIEW, '/tmp/pub/static'],
            [DirectoryList::TMP, '/tmp/var/tmp'],
        ]);
        $convertWrapper = $this->createMock(ConvertWrapper::class);
        $convertWrapper->expects($expectedMessage === null ? $this->once() : $this->never())->method('convert');

        $convertor = $this->getConvertor(
            $this->getConfigMock(),
            $this->getImageFileMock(),
            $convertWrapper,
            directoryList: $directoryList,
            remoteStorageConfig: $this->getRemoteStorageConfigMock(true)
        );

        if ($expectedMessage !== null) {
            $this->expectException(ConvertorException::class);
            $this->expectExceptionMessage($expectedMessage);
        }

        $convertor->convertImage(new Image($path, '/foobar.jpg'));
    }

    public static function getTmpPathsWithCustomMediaFolder(): array
    {
        return [
            'catalog media' => ['/tmp/var/tmp/media/catalog/product/foobar.jpg', null],
            'customer media' => ['/tmp/var/tmp/media/customer/a/b/foobar.jpg', 'is inside a protected media folder'],
            'downloadable media' => [
                '/tmp/var/tmp/media/downloadable/files/foobar.jpg',
                'is inside a protected media folder'
            ],
        ];
    }

    public function testConvertImageAllowsTmpCopiesOfSrcSetImagesWithRemoteStorage()
    {
        $imageFactory = $this->createMock(ImageFactory::class);
        $imageFactory->method('createFromUrl')->willReturnCallback(function (string $url) {
            return new Image('/tmp/var/tmp' . $url, $url);
        });
        $convertWrapper = $this->createMock(ConvertWrapper::class);
        $convertWrapper->expects($this->exactly(2))->method('convert');

        $convertor = $this->getConvertor(
            $this->getConfigMock(),
            $this->getImageFileMock(),
            $convertWrapper,
            null,
            $imageFactory,
            remoteStorageConfig: $this->getRemoteStorageConfigMock(true)
        );
        $image = new Image(
            '/tmp/var/tmp/media/catalog/foobar.jpg',
            '/media/catalog/foobar.jpg',
            '/media/catalog/foobar-2x.jpg 2x'
        );

        $webpImage = $convertor->convertImage($image);
        $this->assertSame('/media/catalog/foobar-2x.webp 2x', $webpImage->getSrcSet());
    }

    public function testConvertImageRejectsTmpCopiesOfProtectedSrcSetImagesWithRemoteStorage()
    {
        $imageFactory = $this->createMock(ImageFactory::class);
        $imageFactory->method('createFromUrl')->willReturnCallback(function (string $url) {
            return new Image('/tmp/var/tmp' . $url, $url);
        });
        $convertWrapper = $this->createMock(ConvertWrapper::class);
        $convertWrapper->expects($this->once())->method('convert');

        $convertor = $this->getConvertor(
            $this->getConfigMock(),
            $this->getImageFileMock(),
            $convertWrapper,
            null,
            $imageFactory,
            remoteStorageConfig: $this->getRemoteStorageConfigMock(true)
        );
        $image = new Image(
            '/tmp/var/tmp/media/catalog/foobar.jpg',
            '/media/catalog/foobar.jpg',
            '/media/customer/foobar-2x.jpg 2x'
        );

        $this->expectException(ConvertorException::class);
        $this->expectExceptionMessage('is inside a protected media folder');
        $convertor->convertImage($image);
    }

    public function testItWillWrapNotFoundExceptionOfSrcSetImage()
    {
        $imageFile = $this->createMock(File::class);
        $imageFile->method('fileExists')->willReturn(true);
        $imageFile->method('needsConversion')->willReturn(true);

        $imageFactory = $this->createMock(ImageFactory::class);
        $imageFactory->method('createFromUrl')
            ->willThrowException(new NotFoundException('URL is not a local file'));

        $convertor = $this->getConvertor($this->getConfigMock(), $imageFile, null, null, $imageFactory);
        $image = new Image(
            '/tmp/pub/test/foobar.jpg',
            '/test/foobar.jpg',
            '/test/foobar.jpg, https://cdn.example.com/foobar.jpg 2x'
        );

        $this->expectException(ConvertorException::class);
        $this->expectExceptionMessage('Unable to convert srcset image: URL is not a local file');
        $convertor->convertImage($image);
    }

    public function testItWillWrapFileSystemExceptionOfSrcSetImage()
    {
        $imageFactory = $this->createMock(ImageFactory::class);
        $imageFactory->method('createFromUrl')
            ->willThrowException(new FileSystemException(new Phrase('Disk error')));

        $convertor = $this->getConvertor($this->getConfigMock(), $this->getImageFileMock(), null, null, $imageFactory);
        $image = new Image('/tmp/pub/test/foobar.jpg', '/test/foobar.jpg', '/test/foobar-2x.jpg 2x');

        $this->expectException(ConvertorException::class);
        $this->expectExceptionMessage('Unable to convert srcset image: Disk error');
        $convertor->convertImage($image);
    }

    public function testItWillThrowExceptionWhenSrcSetWebpImageDoesNotExistAfterConversion()
    {
        $imageFile = $this->createMock(File::class);
        $imageFile->method('fileExists')->willReturnCallback(function (string $path) {
            return $path !== '/tmp/pub/test/foobar-2x.webp';
        });
        $imageFile->method('needsConversion')->willReturn(true);

        $imageFactory = $this->createMock(ImageFactory::class);
        $imageFactory->method('createFromUrl')->willReturnCallback(function (string $url) {
            return new Image('/tmp/pub' . $url, $url);
        });

        $convertor = $this->getConvertor($this->getConfigMock(), $imageFile, null, null, $imageFactory);
        $image = new Image('/tmp/pub/test/foobar.jpg', '/test/foobar.jpg', '/test/foobar-2x.jpg 2x');

        $this->expectException(ConvertorException::class);
        $this->expectExceptionMessage('WebP path "/tmp/pub/test/foobar-2x.webp" does not exist after conversion');
        $convertor->convertImage($image);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('getSymlinkedPaths')]
    public function testConvertImageRejectsSymlinkedFolders(string $symlinkTarget, string $expectedMessage)
    {
        $fileDriver = $this->getFileDriverWithRealPaths([
            '/tmp' => '/tmp',
            '/tmp/pub' => '/tmp/pub',
            '/tmp/pub/media' => '/tmp/pub/media',
            '/tmp/pub/static' => '/tmp/pub/static',
            '/tmp/pub/media/catalog/link' => $symlinkTarget,
        ]);

        $convertWrapper = $this->createMock(ConvertWrapper::class);
        $convertWrapper->expects($this->never())->method('convert');

        $convertor = $this->getConvertor(
            $this->getConfigMock(),
            $this->getImageFileMock(),
            $convertWrapper,
            null,
            null,
            null,
            $fileDriver
        );

        $this->expectException(ConvertorException::class);
        $this->expectExceptionMessage($expectedMessage);
        $convertor->convertImage(new Image('/tmp/pub/media/catalog/link/foobar.jpg', '/foobar.jpg'));
    }

    public static function getSymlinkedPaths(): array
    {
        return [
            'symlink outside of pub' => ['/etc', 'is outside of the media and static folders'],
            'symlink into customer media' => ['/tmp/pub/media/customer', 'is inside a protected media folder'],
        ];
    }

    public function testConvertImageAllowsSymlinkedFolderInsideMedia()
    {
        $fileDriver = $this->getFileDriverWithRealPaths([
            '/tmp' => '/tmp',
            '/tmp/pub' => '/tmp/pub',
            '/tmp/pub/media' => '/tmp/pub/media',
            '/tmp/pub/static' => '/tmp/pub/static',
            '/tmp/pub/media/catalog/link' => '/tmp/pub/media/wysiwyg',
        ]);

        $convertWrapper = $this->createMock(ConvertWrapper::class);
        $convertWrapper->expects($this->once())->method('convert');

        $convertor = $this->getConvertor(
            $this->getConfigMock(),
            $this->getImageFileMock(),
            $convertWrapper,
            null,
            null,
            null,
            $fileDriver
        );

        $webpImage = $convertor->convertImage(new Image('/tmp/pub/media/catalog/link/foobar.jpg', '/foobar.jpg'));
        $this->assertSame('/foobar.webp', $webpImage->getUrl());
    }

    public function testConvertImageWrapsDirectoryListException()
    {
        $directoryList = $this->createMock(DirectoryList::class);
        $directoryList->method('getRoot')->willReturn('/tmp');
        $directoryList->method('getPath')
            ->willThrowException(new FileSystemException(new Phrase('Unknown directory type')));

        $convertWrapper = $this->createMock(ConvertWrapper::class);
        $convertWrapper->expects($this->never())->method('convert');

        $convertor = $this->getConvertor(
            $this->getConfigMock(),
            $this->getImageFileMock(),
            $convertWrapper,
            null,
            null,
            $directoryList
        );

        $this->expectException(ConvertorException::class);
        $this->expectExceptionMessage('Unknown directory type');
        $convertor->convertImage(new Image('/tmp/pub/media/foobar.jpg', '/foobar.jpg'));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('getSupportedImages')]
    public function testConvertImageAcceptsSupportedMimetypes(string $path, string $expectedPath)
    {
        $convertWrapper = $this->createMock(ConvertWrapper::class);
        $convertWrapper->expects($this->once())->method('convert')->with($path, $expectedPath);

        $convertor = $this->getConvertor($this->getConfigMock(), $this->getImageFileMock(), $convertWrapper);
        $webpImage = $convertor->convertImage(new Image($path, '/test/' . basename($path)));

        $this->assertSame($expectedPath, $webpImage->getPath());
    }

    public static function getSupportedImages(): array
    {
        return [
            'jpg' => ['/tmp/pub/test/foobar.jpg', '/tmp/pub/test/foobar.webp'],
            'jpeg' => ['/tmp/pub/test/foobar.jpeg', '/tmp/pub/test/foobar.webp'],
            'png' => ['/tmp/pub/test/foobar.png', '/tmp/pub/test/foobar.webp'],
        ];
    }

    /**
     * @param bool $enabled
     * @param bool $allowImageCreation
     * @return Config&MockObject
     */
    private function getConfigMock(bool $enabled = true, bool $allowImageCreation = true): Config
    {
        $config = $this->createMock(Config::class);
        $config->method('enabled')->willReturn($enabled);
        $config->method('allowImageCreation')->willReturn($allowImageCreation);
        return $config;
    }

    /**
     * @return TargetImageFactory&MockObject
     */
    private function getTargetImageFactory(): TargetImageFactory
    {
        $targetImageFactory = $this->createMock(TargetImageFactory::class);
        $targetImageFactory->method('create')->willReturnCallback(function (Image $image, string $suffix) {
            $replace = function (string $value) use ($suffix) {
                return (string)preg_replace('/\.(jpg|jpeg|png)$/', '.' . $suffix, $value);
            };

            $url = (string)preg_replace('/\?.*$/', '', $image->getUrl());

            return new Image($replace($image->getPath()), $replace($url), null, $image->getQuery());
        });

        return $targetImageFactory;
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('getFileSizes')]
    public function testConvertImageSkipsWebpImageThatIsNotSmallerThanSource(int $webpSize)
    {
        $config = $this->getConfigMock();
        $config->method('skipLargerWebp')->willReturn(true);

        $convertor = $this->getConvertor(
            $config,
            $this->getImageFileMock(),
            null,
            null,
            null,
            null,
            $this->getFileDriverWithSizes(['/tmp/pub/test/foobar.jpg' => 1000, '/tmp/pub/test/foobar.webp' => $webpSize])
        );

        $this->expectException(ConvertorException::class);
        $this->expectExceptionMessage('WebP image "/tmp/pub/test/foobar.webp" is not smaller than the original image');
        $convertor->convertImage(new Image('/tmp/pub/test/foobar.jpg', '/test/foobar.jpg'));
    }

    public static function getFileSizes(): array
    {
        return [
            'larger' => [3500],
            'equal' => [1000],
        ];
    }

    public function testConvertImageReturnsWebpImageThatIsSmallerThanSource()
    {
        $config = $this->getConfigMock();
        $config->method('skipLargerWebp')->willReturn(true);

        $convertor = $this->getConvertor(
            $config,
            $this->getImageFileMock(),
            null,
            null,
            null,
            null,
            $this->getFileDriverWithSizes(['/tmp/pub/test/foobar.jpg' => 1000, '/tmp/pub/test/foobar.webp' => 600])
        );

        $webpImage = $convertor->convertImage(new Image('/tmp/pub/test/foobar.jpg', '/test/foobar.jpg'));
        $this->assertSame('/tmp/pub/test/foobar.webp', $webpImage->getPath());
    }

    public function testConvertImageReturnsLargerWebpImageWhenSizeCheckIsDisabled()
    {
        $config = $this->getConfigMock();
        $config->method('skipLargerWebp')->willReturn(false);
        $fileDriver = $this->getFileDriverWithSizes([]);
        $fileDriver->expects($this->never())->method('stat');

        $convertor = $this->getConvertor($config, $this->getImageFileMock(), null, null, null, null, $fileDriver);

        $webpImage = $convertor->convertImage(new Image('/tmp/pub/test/foobar.jpg', '/test/foobar.jpg'));
        $this->assertSame('/tmp/pub/test/foobar.webp', $webpImage->getPath());
    }

    public function testConvertImageChecksSizeWhenConversionIsNotNeeded()
    {
        $config = $this->getConfigMock();
        $config->method('skipLargerWebp')->willReturn(true);
        $imageFile = $this->createMock(File::class);
        $imageFile->method('fileExists')->willReturn(true);
        $imageFile->method('needsConversion')->willReturn(false);
        $convertWrapper = $this->createMock(ConvertWrapper::class);
        $convertWrapper->expects($this->never())->method('convert');

        $convertor = $this->getConvertor(
            $config,
            $imageFile,
            $convertWrapper,
            null,
            null,
            null,
            $this->getFileDriverWithSizes(['/tmp/pub/test/foobar.jpg' => 1000, '/tmp/pub/test/foobar.webp' => 3500])
        );

        $this->expectException(ConvertorException::class);
        $this->expectExceptionMessage('is not smaller than the original image');
        $convertor->convertImage(new Image('/tmp/pub/test/foobar.jpg', '/test/foobar.jpg'));
    }

    public function testConvertImageReturnsWebpImageWhenSizeCannotBeRead()
    {
        $config = $this->getConfigMock();
        $config->method('skipLargerWebp')->willReturn(true);
        $fileDriver = $this->createMock(FileDriver::class);
        $fileDriver->method('stat')->willThrowException(new FileSystemException(new Phrase('Cannot stat')));

        $convertor = $this->getConvertor($config, $this->getImageFileMock(), null, null, null, null, $fileDriver);

        $webpImage = $convertor->convertImage(new Image('/tmp/pub/test/foobar.jpg', '/test/foobar.jpg'));
        $this->assertSame('/tmp/pub/test/foobar.webp', $webpImage->getPath());
    }

    public function testConvertImageThrowsExceptionWhenFileContentIsNotSupported()
    {
        $convertWrapper = $this->createMock(ConvertWrapper::class);
        $convertWrapper->expects($this->never())->method('convert');
        $mime = $this->getMimeMock('image/webp');

        $convertor = $this->getConvertor(
            $this->getConfigMock(),
            $this->getImageFileMock(),
            $convertWrapper,
            null,
            null,
            null,
            null,
            $mime
        );

        $this->expectException(ConvertorException::class);
        $this->expectExceptionMessage(
            'Source "/tmp/pub/test/foobar.png" has mimetype "image/webp" which is not supported'
        );
        $convertor->convertImage(new Image('/tmp/pub/test/foobar.png', '/test/foobar.png'));
    }

    public function testConvertImageConvertsJpegContentWithPngExtension()
    {
        $convertWrapper = $this->createMock(ConvertWrapper::class);
        $convertWrapper->expects($this->once())
            ->method('convert')
            ->with('/tmp/pub/test/foobar.png', '/tmp/pub/test/foobar.webp');
        $mime = $this->createMock(Mime::class);
        $mime->expects($this->once())
            ->method('getMimeType')
            ->with('/tmp/pub/test/foobar.png')
            ->willReturn('image/jpeg');

        $convertor = $this->getConvertor(
            $this->getConfigMock(),
            $this->getImageFileMock(),
            $convertWrapper,
            null,
            null,
            null,
            null,
            $mime
        );

        $webpImage = $convertor->convertImage(new Image('/tmp/pub/test/foobar.png', '/test/foobar.png'));
        $this->assertSame('/tmp/pub/test/foobar.webp', $webpImage->getPath());
    }

    public function testConvertImageSkipsFileContentCheckWhenConversionIsNotNeeded()
    {
        $imageFile = $this->createMock(File::class);
        $imageFile->method('fileExists')->willReturn(true);
        $imageFile->method('needsConversion')->willReturn(false);
        $mime = $this->createMock(Mime::class);
        $mime->expects($this->never())->method('getMimeType');

        $convertor = $this->getConvertor($this->getConfigMock(), $imageFile, null, null, null, null, null, $mime);
        $webpImage = $convertor->convertImage(new Image('/tmp/pub/test/foobar.png', '/test/foobar.png'));
        $this->assertSame('/tmp/pub/test/foobar.webp', $webpImage->getPath());
    }

    public function testConvertImageThrowsExceptionWhenFileContentCannotBeRead()
    {
        $convertWrapper = $this->createMock(ConvertWrapper::class);
        $convertWrapper->expects($this->never())->method('convert');
        $mime = $this->createMock(Mime::class);
        $mime->method('getMimeType')->willThrowException(new FileSystemException(new Phrase('Unreadable')));

        $convertor = $this->getConvertor(
            $this->getConfigMock(),
            $this->getImageFileMock(),
            $convertWrapper,
            null,
            null,
            null,
            null,
            $mime
        );

        $this->expectException(ConvertorException::class);
        $this->expectExceptionMessage('Unreadable');
        $convertor->convertImage(new Image('/tmp/pub/test/foobar.png', '/test/foobar.png'));
    }

    /**
     * @param Config|null $config
     * @param File|null $file
     * @param ConvertWrapper|null $convertWrapper
     * @param TargetImageFactory|null $targetImageFactory
     * @param ImageFactory|null $imageFactory
     * @param DirectoryList|null $directoryList
     * @param FileDriver|null $fileDriver
     * @param Mime|null $mime
     * @param RemoteStorageConfig|null $remoteStorageConfig
     * @return Convertor
     */
    private function getConvertor(
        ?Config $config = null,
        ?File $file = null,
        ?ConvertWrapper $convertWrapper = null,
        ?TargetImageFactory $targetImageFactory = null,
        ?ImageFactory $imageFactory = null,
        ?DirectoryList $directoryList = null,
        ?FileDriver $fileDriver = null,
        ?Mime $mime = null,
        ?RemoteStorageConfig $remoteStorageConfig = null
    ): Convertor {
        return new Convertor(
            $config ?? $this->createMock(Config::class),
            $file ?? $this->createMock(File::class),
            $convertWrapper ?? $this->createMock(ConvertWrapper::class),
            $targetImageFactory ?? $this->getTargetImageFactory(),
            $imageFactory ?? $this->createMock(ImageFactory::class),
            $directoryList ?? $this->getDirectoryList(),
            $fileDriver ?? $this->createMock(FileDriver::class),
            $mime ?? $this->getMimeMock(),
            $remoteStorageConfig ?? $this->getRemoteStorageConfigMock(false)
        );
    }

    /**
     * @return Mime&MockObject
     */
    private function getMimeMock(string $mimetype = 'image/jpeg'): Mime
    {
        $mime = $this->createMock(Mime::class);
        $mime->method('getMimeType')->willReturn($mimetype);

        return $mime;
    }

    /**
     * @param array<string, string> $realPaths
     * @return FileDriver&MockObject
     */
    private function getFileDriverWithRealPaths(array $realPaths): FileDriver
    {
        $fileDriver = $this->createMock(FileDriver::class);
        $fileDriver->method('getRealPath')->willReturnCallback(function (string $path) use ($realPaths) {
            return $realPaths[$path] ?? false;
        });

        return $fileDriver;
    }

    /**
     * @param array<string, int> $sizes
     * @return FileDriver&MockObject
     */
    private function getFileDriverWithSizes(array $sizes): FileDriver
    {
        $fileDriver = $this->createMock(FileDriver::class);
        $fileDriver->method('stat')->willReturnCallback(function (string $path) use ($sizes) {
            return ['size' => $sizes[$path] ?? 0];
        });

        return $fileDriver;
    }

    /**
     * @return File&MockObject
     */
    private function getImageFileMock(): File
    {
        $imageFile = $this->createMock(File::class);
        $imageFile->method('fileExists')->willReturn(true);
        $imageFile->method('needsConversion')->willReturn(true);

        return $imageFile;
    }

    /**
     * @param bool $enabled
     * @return RemoteStorageConfig&MockObject
     */
    private function getRemoteStorageConfigMock(bool $enabled): RemoteStorageConfig
    {
        $remoteStorageConfig = $this->createMock(RemoteStorageConfig::class);
        $remoteStorageConfig->method('isEnabled')->willReturn($enabled);
        return $remoteStorageConfig;
    }

    /**
     * @return DirectoryList&MockObject
     */
    private function getDirectoryList(): DirectoryList
    {
        $directoryList = $this->createMock(DirectoryList::class);
        $directoryList->method('getRoot')->willReturn('/tmp');
        $directoryList->method('getPath')->willReturnMap([
            [DirectoryList::PUB, '/tmp/pub'],
            [DirectoryList::MEDIA, '/tmp/pub/media'],
            [DirectoryList::STATIC_VIEW, '/tmp/pub/static'],
            [DirectoryList::TMP, '/tmp/var/tmp'],
        ]);

        return $directoryList;
    }
}
