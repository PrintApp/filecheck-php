<?php

declare(strict_types=1);

namespace Filecheck\Tests\Unit;

use Filecheck\Exception\ApiException;
use Filecheck\Exception\InvalidRequestException;
use Filecheck\Tests\Support\MockTransport;
use Filecheck\Tests\Support\TestCase;

final class UploadsTest extends TestCase
{
    public function testPresignsThenMultipartPostsWithFieldsBeforeFile(): void
    {
        $this->transport
            ->queueFixture(200, 'upload.presign.json')
            ->queue(204);

        $upload = $this->client()->uploads->create('%PDF-1.7 test', [
            'mime_type' => 'application/pdf',
            'file_name' => 'artwork.pdf',
        ]);

        $this->assertSame('upload_01jf8n2p3uvw8j2l4n6p8r0t2v', $upload->fileRef);

        // Leg 1: presign with mimeType + sizeBytes
        $presignRequest = $this->transport->requests[0];
        $this->assertSame('https://api.filecheck.io/uploads', $presignRequest['url']);
        $presignBody = json_decode((string) $presignRequest['body'], true);
        $this->assertSame('application/pdf', $presignBody['mimeType']);
        $this->assertSame(13, $presignBody['sizeBytes']);

        // Leg 2: S3 multipart POST — fields before the file part, no auth header
        $s3Request = $this->transport->requests[1];
        $this->assertSame('https://fc-uploads.s3.amazonaws.com/', $s3Request['url']);
        $this->assertArrayNotHasKey('authorization', $s3Request['headers']);
        $this->assertStringStartsWith('multipart/form-data; boundary=', $s3Request['headers']['content-type']);

        $body = (string) $s3Request['body'];
        $fields = MockTransport::fixtureJson('upload.presign.json')['upload']['fields'];
        foreach ($fields as $name => $value) {
            $this->assertStringContainsString("name=\"{$name}\"", $body);
            $this->assertLessThan(
                strpos($body, 'name="file"'),
                strpos($body, "name=\"{$name}\""),
                "field {$name} must precede the file part",
            );
        }
        $this->assertStringContainsString('filename="artwork.pdf"', $body);
        $this->assertStringContainsString('%PDF-1.7 test', $body);
    }

    public function testRejectsOversizeFilesBeforeTouchingS3(): void
    {
        $presign = MockTransport::fixtureJson('upload.presign.json');
        $presign['maxBytes'] = 4;
        $this->transport->queue(200, json_encode($presign, JSON_THROW_ON_ERROR));

        try {
            $this->client()->uploads->create('too large');
            $this->fail('expected InvalidRequestException');
        } catch (InvalidRequestException) {
            $this->assertCount(1, $this->transport->requests);
        }
    }

    public function testSurfacesS3LegFailures(): void
    {
        $this->transport
            ->queueFixture(200, 'upload.presign.json')
            ->queue(403, '<Error><Code>AccessDenied</Code></Error>');

        try {
            $this->client()->uploads->create('x');
            $this->fail('expected ApiException');
        } catch (ApiException $e) {
            $this->assertStringContainsString('S3 upload leg', $e->getMessage());
            $this->assertSame(403, $e->status);
        }
    }

    public function testAcceptsAFilePath(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'fc');
        $this->assertIsString($path);
        file_put_contents($path, 'file-on-disk');

        $this->transport
            ->queueFixture(200, 'upload.presign.json')
            ->queue(204);

        $upload = $this->client()->uploads->create($path);
        $this->assertStringStartsWith('upload_', $upload->fileRef);
        $this->assertStringContainsString('file-on-disk', (string) $this->transport->requests[1]['body']);
        unlink($path);
    }

    public function testAcceptsAStream(): void
    {
        $stream = fopen('php://memory', 'r+');
        $this->assertIsResource($stream);
        fwrite($stream, 'stream-bytes');
        rewind($stream);

        $this->transport
            ->queueFixture(200, 'upload.presign.json')
            ->queue(201);

        $upload = $this->client()->uploads->create($stream);
        $this->assertStringStartsWith('upload_', $upload->fileRef);
        $this->assertStringContainsString('stream-bytes', (string) $this->transport->requests[1]['body']);
        fclose($stream);
    }
}
