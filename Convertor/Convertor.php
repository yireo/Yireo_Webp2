<?php declare(strict_types=1);

namespace Yireo\Webp2\Convertor;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Magento\Framework\Filesystem\Driver\File\Mime;
use Magento\Framework\View\Asset\File\NotFoundException;
use Magento\RemoteStorage\Model\Config as RemoteStorageConfig;
use WebPConvert\Convert\Exceptions\ConversionFailed\InvalidInput\InvalidImageTypeException;
use WebPConvert\Convert\Exceptions\ConversionFailedException;
use Yireo\NextGenImages\Convertor\ConvertorInterface;
use Yireo\NextGenImages\Exception\ConvertorException;
use Yireo\NextGenImages\Image\Image;
use Yireo\NextGenImages\Image\ImageFactory;
use Yireo\NextGenImages\Image\TargetImageFactory;
use Yireo\NextGenImages\Util\File;
use Yireo\Webp2\Config\Config;
use Yireo\Webp2\Exception\InvalidConvertorException;
use WebPConvert\Exceptions\InvalidInput\InvalidImageTypeException as InvalidInputImageTypeException;
use WebPConvert\Exceptions\InvalidInputException;

class Convertor implements ConvertorInterface
{
    private const PROTECTED_MEDIA_FOLDERS = [
        'customer',
        'customer_address',
        'custom_options',
        'downloadable',
        'import',
    ];

    private const SUPPORTED_MIMETYPES = ['image/jpeg', 'image/jpg', 'image/png'];

    /**
     * @var Config
     */
    private $config;

    /**
     * @var File
     */
    private $imageFile;

    /**
     * @var ConvertWrapper
     */
    private $convertWrapper;

    /**
     * @var TargetImageFactory
     */
    private $targetImageFactory;

    /**
     * @var ImageFactory
     */
    private $imageFactory;

    /**
     * @var DirectoryList
     */
    private $directoryList;

    /**
     * @var FileDriver
     */
    private $fileDriver;

    /**
     * @var Mime
     */
    private $mime;

    /**
     * @var RemoteStorageConfig|null
     */
    private $remoteStorageConfig;

    /**
     * Convertor constructor.
     * @param Config $config
     * @param File $imageFile
     * @param ConvertWrapper $convertWrapper
     * @param TargetImageFactory $targetImageFactory
     * @param ImageFactory $imageFactory
     * @param DirectoryList $directoryList
     * @param FileDriver $fileDriver
     * @param Mime $mime
     * @param RemoteStorageConfig|null $remoteStorageConfig
     */
    public function __construct(
        Config $config,
        File $imageFile,
        ConvertWrapper $convertWrapper,
        TargetImageFactory $targetImageFactory,
        ImageFactory $imageFactory,
        DirectoryList $directoryList,
        FileDriver $fileDriver,
        Mime $mime,
        ?RemoteStorageConfig $remoteStorageConfig = null
    ) {
        $this->config = $config;
        $this->imageFile = $imageFile;
        $this->convertWrapper = $convertWrapper;
        $this->targetImageFactory = $targetImageFactory;
        $this->imageFactory = $imageFactory;
        $this->directoryList = $directoryList;
        $this->fileDriver = $fileDriver;
        $this->mime = $mime;
        $this->remoteStorageConfig = $remoteStorageConfig;
    }

    /**
     * @param Image $image
     * @return Image
     * @throws ConvertorException
     * @throws FileSystemException
     */
    public function convertImage(Image $image): Image
    {
        if (!$this->config->enabled()) {
            throw new ConvertorException('WebP conversion is not enabled');
        }

        $this->assertSupportedMimetype($image);

        // @todo: https://gitlab.hyva.io/hyva-themes/hyva-compat/magento2-yireo-next-gen-images/-/blob/main/src/Plugin/ConverterPlugin.php#L50

        $webpImage = $this->targetImageFactory->create($image, 'webp');
        $this->convert($image->getPath(), $webpImage->getPath());

        if (!$this->imageFile->fileExists($webpImage->getPath())) {
            throw new ConvertorException('WebP path "'.$webpImage->getPath().'" does not exist after conversion');
        }

        $this->assertSmallerThanSource($image->getPath(), $webpImage->getPath());

        if (!empty($image->getSrcSet())) {
            $webpImage->setSrcSet($this->convertSrcSet($image));
        }

        return $webpImage;
    }

    /**
     * @param string $sourceImagePath
     * @param string $targetImagePath
     * @return bool
     * @throws ConvertorException
     */
    private function convert(string $sourceImagePath, string $targetImagePath): bool
    {
        $this->assertAllowedPath($sourceImagePath);
        $this->assertAllowedPath($targetImagePath);

        if (!$this->imageFile->fileExists($sourceImagePath)) {
            throw new ConvertorException('Source cached image does not exists: '.$sourceImagePath);
        }

        if (!$this->imageFile->needsConversion($sourceImagePath, $targetImagePath)) {
            return true;
        }

        if (!$this->config->enabled() || !$this->config->allowImageCreation()) {
            throw new ConvertorException('WebP conversion is not enabled');
        }

        $this->assertSupportedFileContent($sourceImagePath);

        try {
            $this->convertWrapper->convert($sourceImagePath, $targetImagePath);
        } catch (InvalidImageTypeException|InvalidInputException|InvalidInputImageTypeException $e) {
            return false;
        } catch (ConversionFailedException|InvalidConvertorException $e) {
            throw new ConvertorException($targetImagePath.': '.$e->getMessage());
        }

        return true;
    }

    /**
     * @param Image $image
     * @throws ConvertorException
     */
    private function assertSupportedMimetype(Image $image): void
    {
        if (!in_array($image->getMimetype(), self::SUPPORTED_MIMETYPES)) {
            throw new ConvertorException('The mimetype "'.$image->getMimetype().'" is not supported');
        }
    }

    /**
     * @param string $sourceImagePath
     * @param string $webpImagePath
     * @throws ConvertorException
     */
    private function assertSmallerThanSource(string $sourceImagePath, string $webpImagePath): void
    {
        if (!$this->config->skipLargerWebp()) {
            return;
        }

        $sourceSize = $this->getFileSize($sourceImagePath);
        $webpSize = $this->getFileSize($webpImagePath);
        if ($sourceSize === null || $webpSize === null || $webpSize < $sourceSize) {
            return;
        }

        throw new ConvertorException('WebP image "'.$webpImagePath.'" is not smaller than the original image');
    }

    private function getFileSize(string $path): ?int
    {
        try {
            $stat = $this->fileDriver->stat($path);
        } catch (FileSystemException $exception) {
            return null;
        }

        return isset($stat['size']) ? (int)$stat['size'] : null;
    }

    /**
     * @param string $path
     * @throws ConvertorException
     */
    private function assertSupportedFileContent(string $path): void
    {
        try {
            $mimetype = $this->mime->getMimeType($path);
        } catch (FileSystemException $exception) {
            throw new ConvertorException($exception->getMessage());
        }

        if (!in_array($mimetype, self::SUPPORTED_MIMETYPES)) {
            throw new ConvertorException('Source "'.$path.'" has mimetype "'.$mimetype.'" which is not supported');
        }
    }

    private function convertSrcSet(Image $image): string
    {
        $srcSetImages = explode(',', $image->getSrcSet());
        $webpImageSrcSet = '';
        foreach ($srcSetImages as $srcSetImage) {
            $pieces = explode(' ', trim($srcSetImage, " \n\r\t\v\0"));
            $imageUrl = $pieces[0];
            $descriptor = $this->getValidDescriptor($pieces[1] ?? '');

            try {
                $srcSetImage = $this->imageFactory->createFromUrl($imageUrl);
                $this->assertSupportedMimetype($srcSetImage);
                $srcSetWebpImage = $this->targetImageFactory->create($srcSetImage, 'webp');
            } catch (NotFoundException|FileSystemException $exception) {
                throw new ConvertorException('Unable to convert srcset image: '.$exception->getMessage());
            }

            $this->convert($srcSetImage->getPath(), $srcSetWebpImage->getPath());

            if (!$this->imageFile->fileExists($srcSetWebpImage->getPath())) {
                throw new ConvertorException('WebP path "'.$srcSetWebpImage->getPath().'" does not exist after conversion');
            }

            $webpImageSrcSet .= ($webpImageSrcSet ? ', ' : '') . $srcSetWebpImage->getUrl() . ' ' . $descriptor;
        }

        return $webpImageSrcSet;
    }

    private function getValidDescriptor(string $descriptor): string
    {
        if (preg_match('/^\d+(\.\d+)?[wx]$/', $descriptor)) {
            return $descriptor;
        }

        return '';
    }

    /**
     * @param string $path
     * @throws ConvertorException
     */
    private function assertAllowedPath(string $path): void
    {
        try {
            $rootPubFolder = $this->resolvePath($this->directoryList->getRoot() . '/pub');
            $pubFolder = $this->resolvePath($this->directoryList->getPath(DirectoryList::PUB));
            $mediaFolder = $this->resolvePath($this->directoryList->getPath(DirectoryList::MEDIA));
            $staticFolder = $this->resolvePath($this->directoryList->getPath(DirectoryList::STATIC_VIEW));
        } catch (FileSystemException $exception) {
            throw new ConvertorException($exception->getMessage());
        }

        $folder = $this->resolvePath(dirname($path));
        $protectedRoots = array_unique([$mediaFolder, $pubFolder.'/media', $rootPubFolder.'/media']);
        $allowedFolders = [$rootPubFolder, $pubFolder, $mediaFolder, $staticFolder];

        $this->assertNotInProtectedFolder($folder, $path, $protectedRoots);
        if ($this->isInAllowedFolder($folder, $allowedFolders)) {
            return;
        }

        // With remote storage, Yireo_NextGenImages converts a local copy of the image in var/tmp,
        // so validate the folder of the original image instead
        $originalFolder = $this->getOriginalFolderOfTmpCopy($folder, $mediaFolder, $staticFolder);
        if ($originalFolder !== null) {
            $this->assertNotInProtectedFolder($originalFolder, $path, $protectedRoots);
            if ($this->isInAllowedFolder($originalFolder, $allowedFolders)) {
                return;
            }
        }

        throw new ConvertorException('Path "'.$path.'" is outside of the media and static folders');
    }

    /**
     * Throw an exception when the folder is inside a protected media folder
     *
     * @param string $folder
     * @param string $path
     * @param string[] $protectedRoots
     * @throws ConvertorException
     */
    private function assertNotInProtectedFolder(string $folder, string $path, array $protectedRoots): void
    {
        foreach ($protectedRoots as $protectedRoot) {
            foreach (self::PROTECTED_MEDIA_FOLDERS as $protectedFolder) {
                if ($this->isInFolder($folder, $protectedRoot.'/'.$protectedFolder)) {
                    throw new ConvertorException('Path "'.$path.'" is inside a protected media folder');
                }
            }
        }
    }

    /**
     * Check whether the folder is inside one of the allowed folders
     *
     * @param string $folder
     * @param string[] $allowedFolders
     * @return bool
     */
    private function isInAllowedFolder(string $folder, array $allowedFolders): bool
    {
        foreach ($allowedFolders as $allowedFolder) {
            if ($this->isInFolder($folder, $allowedFolder)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Map a folder inside var/tmp to the folder of the original image, the same way as the remote storage support
     * of Yireo_NextGenImages does: var/tmp/media to the media folder, var/tmp/static to the static folder and
     * everything else in var/tmp to the Magento root. The original folder does not need to exist locally.
     *
     * @param string $folder
     * @param string $mediaFolder
     * @param string $staticFolder
     * @return string|null
     */
    private function getOriginalFolderOfTmpCopy(string $folder, string $mediaFolder, string $staticFolder): ?string
    {
        try {
            $tmpFolder = $this->resolvePath($this->directoryList->getPath(DirectoryList::TMP));
        } catch (FileSystemException $exception) {
            return null;
        }

        if (!$this->isInFolder($folder, $tmpFolder) || !$this->isRemoteStorageEnabled()) {
            return null;
        }

        $relativeFolder = substr($folder, strlen($tmpFolder));
        $tmpSubFolders = [
            '/'.DirectoryList::MEDIA => $mediaFolder,
            '/'.DirectoryList::STATIC_VIEW => $staticFolder,
        ];

        foreach ($tmpSubFolders as $tmpSubFolder => $originalFolder) {
            if ($this->isInFolder($relativeFolder, $tmpSubFolder)) {
                return $this->resolvePath($originalFolder.substr($relativeFolder, strlen($tmpSubFolder)));
            }
        }

        return $this->resolvePath($this->directoryList->getRoot().$relativeFolder);
    }

    /**
     * Check whether Magento's remote storage is enabled
     *
     * @return bool
     */
    private function isRemoteStorageEnabled(): bool
    {
        if ($this->remoteStorageConfig === null) {
            $this->remoteStorageConfig = ObjectManager::getInstance()->get(RemoteStorageConfig::class);
        }

        return $this->remoteStorageConfig->isEnabled();
    }

    private function isInFolder(string $path, string $folder): bool
    {
        return $path === $folder || str_starts_with($path, $folder.'/');
    }

    private function resolvePath(string $path): string
    {
        $normalizedPath = $this->normalizePath($path);
        $missingSegments = [];
        $currentPath = $normalizedPath;
        while ($currentPath !== '/') {
            $realPath = $this->fileDriver->getRealPath($currentPath);
            if (is_string($realPath) && $realPath !== '') {
                array_unshift($missingSegments, rtrim($realPath, '/'));
                return implode('/', $missingSegments);
            }

            array_unshift($missingSegments, basename($currentPath));
            $currentPath = dirname($currentPath);
        }

        return $normalizedPath;
    }

    private function normalizePath(string $path): string
    {
        $segments = [];
        foreach (explode('/', str_replace('\\', '/', $path)) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                array_pop($segments);
                continue;
            }

            $segments[] = $segment;
        }

        return '/'.implode('/', $segments);
    }
}
