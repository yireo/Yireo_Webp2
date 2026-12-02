<?php

declare(strict_types=1);

namespace Yireo\Webp2\Test\Eris;

use Eris\Generators;
use Eris\TestTrait;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem\Driver\File;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Yireo\Webp2\Config\Config;
use Yireo\Webp2\Convertor\ConvertWrapper;

final class ConvertWrapperTest extends TestCase
{
    use TestTrait;

    public function testBackupFailureLeavesOnlyCurrentDestinationsAfterConversionFails(): void
    {
        $directory = sys_get_temp_dir() . '/webp2-' . bin2hex(random_bytes(8));
        mkdir($directory);
        $source = $directory . '/source.jpg';
        $destination = $directory . '/source.webp';
        $directoryList = $this->createStub(DirectoryList::class);
        $directoryList->method('getPath')->willReturn($source);
        $config = $this->createStub(Config::class);
        $config->method('getConvertors')->willReturn(['unknown']);
        $wrapper = new ConvertWrapper($config, new NullLogger(), new File(), $directoryList);

        try {
            file_put_contents($source, 'source image');
            $sourceTime = 1700000000;
            touch($source, $sourceTime);

            $this->forAll(Generators::int(), Generators::string())->then(
                function (int $offset, string $contents) use ($wrapper, $source, $destination, $sourceTime): void {
                    file_put_contents($destination, $contents);
                    touch($destination, $sourceTime + $offset);
                    clearstatcache();
                    $wrapper->convert($source, $destination);

                    if ($offset < 0) {
                        self::assertFileDoesNotExist($destination);
                    } else {
                        self::assertSame($contents, file_get_contents($destination));
                        self::assertSame($sourceTime + $offset, filemtime($destination));
                    }
                    self::assertSame('source image', file_get_contents($source));
                }
            );
        } finally {
            if (is_file($destination)) {
                unlink($destination);
            }
            unlink($source);
            rmdir($directory);
        }
    }
}
