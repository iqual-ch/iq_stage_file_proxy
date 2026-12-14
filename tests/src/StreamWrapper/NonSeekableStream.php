<?php

namespace Drupal\Tests\iq_stage_file_proxy\StreamWrapper;

/**
 * A read-only stream wrapper that cannot seek, like PHP's HTTP wrapper.
 *
 * Serves files from a local fixture directory: noseek://origin/any/path/x.jpg
 * reads static::$directory/x.jpg.
 */
class NonSeekableStream {

  /**
   * The scheme the wrapper is registered under.
   */
  const SCHEME = 'noseek';

  /**
   * The fixture directory files are served from.
   *
   * @var string
   */
  public static string $directory = '';

  /**
   * The stream context, set by PHP.
   *
   * @var resource|null
   */
  public $context;

  /**
   * The underlying file handle.
   *
   * @var resource|null
   */
  protected $handle;

  /**
   * Maps a noseek:// URL to the fixture file.
   */
  protected static function fixturePath(string $url): string {
    return static::$directory . '/' . basename(rawurldecode((string) parse_url($url, PHP_URL_PATH)));
  }

  /**
   * Opens the fixture file.
   */
  // phpcs:ignore
  public function stream_open($path, $mode, $options, &$opened_path) {
    $this->handle = @fopen(static::fixturePath($path), 'rb');
    return (bool) $this->handle;
  }

  /**
   * Reads from the fixture file.
   */
  // phpcs:ignore
  public function stream_read($count) {
    return fread($this->handle, $count);
  }

  /**
   * Checks for end of file.
   */
  // phpcs:ignore
  public function stream_eof() {
    return feof($this->handle);
  }

  /**
   * Refuses to seek.
   */
  // phpcs:ignore
  public function stream_seek($offset, $whence = SEEK_SET) {
    return FALSE;
  }

  /**
   * Returns the read position.
   */
  // phpcs:ignore
  public function stream_tell() {
    return ftell($this->handle);
  }

  /**
   * Stats the open fixture file.
   */
  // phpcs:ignore
  public function stream_stat() {
    return fstat($this->handle);
  }

  /**
   * Closes the fixture file.
   */
  // phpcs:ignore
  public function stream_close() {
    fclose($this->handle);
  }

  /**
   * Stats a fixture file.
   */
  // phpcs:ignore
  public function url_stat($path, $flags) {
    return @stat(static::fixturePath($path));
  }

}
