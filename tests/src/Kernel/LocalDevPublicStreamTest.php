<?php

namespace Drupal\Tests\iq_stage_file_proxy\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\iq_stage_file_proxy\StreamWrapper\NonSeekableStream;
use Drupal\iq_stage_file_proxy\StreamWrapper\LocalDevPublicStream;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests reading public files that only exist on the remote instance.
 *
 * @coversDefaultClass \Drupal\iq_stage_file_proxy\StreamWrapper\LocalDevPublicStream
 * @group iq_stage_file_proxy
 */
#[CoversClass(LocalDevPublicStream::class)]
#[Group('iq_stage_file_proxy')]
#[RunTestsInSeparateProcesses]
#[RequiresPhpExtension('gd')]
class LocalDevPublicStreamTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'iq_stage_file_proxy'];

  /**
   * The fixture directory standing in for the remote instance.
   *
   * @var string
   */
  protected string $remoteDirectory;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->remoteDirectory = sys_get_temp_dir() . '/iq_stage_file_proxy_' . $this->randomMachineName();
    mkdir($this->remoteDirectory);
    NonSeekableStream::$directory = $this->remoteDirectory;
    stream_wrapper_register(NonSeekableStream::SCHEME, NonSeekableStream::class);
    // Configured from settings.php in real setups, see README.md.
    $GLOBALS['config']['iq_stage_file_proxy.settings']['remote_instance'] = NonSeekableStream::SCHEME . '://origin';
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    unset($GLOBALS['config']['iq_stage_file_proxy.settings']);
    stream_wrapper_unregister(NonSeekableStream::SCHEME);
    \Drupal::service('file_system')->deleteRecursive($this->remoteDirectory);
    parent::tearDown();
  }

  /**
   * Remote images with large metadata blocks can be inspected and read.
   *
   * Getimagesize() seeks past JPEG segments. Camera photos carry several
   * metadata segments (EXIF, IPTC, XMP, ICC) of a few KB each; skipping them
   * across read chunks fails on a non-seekable remote stream.
   */
  public function testRemoteImageIsSeekable(): void {
    $data = $this->createJpegWithMetadata(40, 30);
    file_put_contents($this->remoteDirectory . '/photo.jpg', $data);

    $info = getimagesize('public://photo.jpg');
    $this->assertIsArray($info);
    $this->assertSame([40, 30, IMAGETYPE_JPEG], [$info[0], $info[1], $info[2]]);
    $this->assertSame($data, file_get_contents('public://photo.jpg'));
  }

  /**
   * Missing remote files cannot be opened.
   */
  public function testMissingRemoteFile(): void {
    $this->assertFalse(@fopen('public://missing.jpg', 'rb'));
  }

  /**
   * Creates a JPEG with metadata segments like a camera photo.
   */
  protected function createJpegWithMetadata(int $width, int $height): string {
    $image = imagecreatetruecolor($width, $height);
    ob_start();
    imagejpeg($image);
    $jpeg = ob_get_clean();
    $segments = '';
    // APP1 (EXIF), APP13 (IPTC), APP1 (XMP) and APP2 (ICC) segments. Their
    // payload contains 0xFF bytes, as real metadata does: a reader that fails
    // to skip a segment mistakes them for markers (here: start of scan).
    foreach ([[0xE1, 3926], [0xED, 5550], [0xE1, 5093], [0xE2, 3160]] as [$marker, $length]) {
      $segments .= "\xFF" . chr($marker) . pack('n', $length) . substr(str_repeat("\xFF\xDA", $length), 0, $length - 2);
    }
    // Insert the segments right after the SOI marker.
    return substr($jpeg, 0, 2) . $segments . substr($jpeg, 2);
  }

}
