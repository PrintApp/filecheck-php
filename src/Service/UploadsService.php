<?php

declare(strict_types=1);

namespace Filecheck\Service;

use Filecheck\Data\Upload;
use Filecheck\Exception\ApiException;
use Filecheck\Exception\InvalidRequestException;

final class UploadsService extends AbstractService
{
    /**
     * Upload a file for later use as a job source. Performs both legs:
     * `POST /uploads` for a presigned S3 POST, then the multipart upload
     * itself. Max 500 MB (the whole file is held in memory for the
     * multipart body — stream-based upload may come later).
     *
     * @param string|resource $file Path to a readable file, raw bytes, or an open stream.
     * @param array{mime_type?: string, file_name?: string} $options
     */
    public function create(mixed $file, array $options = []): Upload
    {
        [$contents, $inferredName] = self::readInput($file);
        $mimeType = $options['mime_type'] ?? null;
        $fileName = $options['file_name'] ?? $inferredName ?? 'file';

        $presign = $this->requestor->json('POST', '/uploads', [], array_filter([
            'mimeType' => $mimeType,
            'sizeBytes' => \strlen($contents),
        ], static fn ($v) => $v !== null), false);

        $data = $presign['data'];
        $upload = \is_array($data['upload'] ?? null) ? $data['upload'] : [];
        $fields = \is_array($upload['fields'] ?? null) ? $upload['fields'] : [];
        $url = \is_string($upload['url'] ?? null) ? $upload['url'] : '';
        $maxBytes = (int) ($data['maxBytes'] ?? 0);

        if ($maxBytes > 0 && \strlen($contents) > $maxBytes) {
            throw new InvalidRequestException(
                \sprintf('File is %d bytes; the upload limit is %d bytes', \strlen($contents), $maxBytes),
            );
        }

        // S3 presigned POST: policy fields first, the file part LAST.
        $boundary = '----filecheck' . bin2hex(random_bytes(12));
        $body = '';
        foreach ($fields as $name => $value) {
            $body .= "--{$boundary}\r\n";
            $body .= 'Content-Disposition: form-data; name="' . (string) $name . "\"\r\n\r\n";
            $body .= (string) $value . "\r\n";
        }
        $body .= "--{$boundary}\r\n";
        $body .= 'Content-Disposition: form-data; name="file"; filename="' . str_replace('"', '', $fileName) . "\"\r\n";
        if ($mimeType !== null) {
            $body .= "Content-Type: {$mimeType}\r\n";
        }
        $body .= "\r\n{$contents}\r\n--{$boundary}--\r\n";

        $response = $this->requestor->transport()->request('POST', $url, [
            'content-type' => "multipart/form-data; boundary={$boundary}",
        ], $body);

        if (!\in_array($response->status, [200, 201, 204], true)) {
            throw new ApiException(
                "S3 upload leg failed with status {$response->status}",
                $response->status,
                null,
                $response->body,
            );
        }

        return new Upload(
            fileRef: (string) ($data['fileRef'] ?? ''),
            maxBytes: $maxBytes,
            expiresIn: (int) ($data['expiresIn'] ?? 0),
        );
    }

    /**
     * @param string|resource $file
     * @return array{0: string, 1: string|null}
     */
    private static function readInput(mixed $file): array
    {
        if (\is_resource($file)) {
            $contents = stream_get_contents($file);
            if ($contents === false) {
                throw new InvalidRequestException('Unable to read the supplied stream');
            }

            return [$contents, null];
        }

        if (\is_string($file)) {
            // Heuristic: an existing readable path is a file; anything else is raw bytes.
            if (\strlen($file) < 4096 && !str_contains($file, "\0") && is_file($file)) {
                $contents = file_get_contents($file);
                if ($contents === false) {
                    throw new InvalidRequestException("Unable to read file: {$file}");
                }

                return [$contents, basename($file)];
            }

            return [$file, null];
        }

        throw new InvalidRequestException('uploads->create() accepts a file path, raw bytes, or an open stream');
    }
}
