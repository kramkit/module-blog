<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Adminhtml;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem;
use Magento\MediaStorage\Model\File\UploaderFactory;

final class ImageUpload
{
    private const IMAGE_TYPES = [
        'jpg' => IMAGETYPE_JPEG,
        'jpeg' => IMAGETYPE_JPEG,
        'png' => IMAGETYPE_PNG,
        'gif' => IMAGETYPE_GIF,
        'webp' => IMAGETYPE_WEBP,
    ];

    public function __construct(
        private readonly UploaderFactory $uploaderFactory,
        private readonly Filesystem $filesystem
    ) {
    }

    public function upload(): string
    {
        $uploader = $this->uploaderFactory->create(['fileId' => 'image']);
        $extension = strtolower((string) $uploader->getFileExtension());
        if (!isset(self::IMAGE_TYPES[$extension])) {
            throw new LocalizedException(__('Choose a JPEG, PNG, GIF or WebP image.'));
        }
        $uploader->setAllowedExtensions(array_keys(self::IMAGE_TYPES));
        $uploader->setAllowRenameFiles(true);
        $validator = new class (self::IMAGE_TYPES[$extension]) {
            public function __construct(private readonly int $type)
            {
            }

            public function validate(string $path): void
            {
                $size = filesize($path);
                $image = @getimagesize($path);
                if (!$size || $size > 8 * 1024 * 1024 || !$image || $image[2] !== $this->type
                    || $image[0] > 8000 || $image[1] > 8000) {
                    throw new LocalizedException(__('Choose a valid image under 8 MB and within 8,000 pixels per side.'));
                }
            }
        };
        $uploader->addValidateCallback('blog_image', $validator, 'validate');
        $directory = 'kramkit/blog/' . gmdate('Y/m');
        $media = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
        $media->create($directory);
        $file = $uploader->save($media->getAbsolutePath($directory), bin2hex(random_bytes(16)) . '.' . $extension);
        if (!is_array($file) || empty($file['file'])) {
            throw new LocalizedException(__('The image could not be uploaded.'));
        }
        return $directory . '/' . basename($file['file']);
    }
}
