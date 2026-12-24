<?php
declare(strict_types=1);

namespace KramKit\Blog\Api\Data;

use Magento\Framework\Api\AbstractSimpleObject;

/** @api */
class Article extends AbstractSimpleObject
{
    public function __construct()
    {
        parent::__construct();
    }

    /** @return int|null */
    public function getId(): ?int
    {
        return $this->_get('id');
    }

    /**
     * @param int|null $value
     * @return void
     */
    public function setId(?int $value): void
    {
        $this->setData('id', $value);
    }

    /** @return int|null */
    public function getVersion(): ?int
    {
        return $this->_get('version');
    }

    /**
     * @param int|null $value
     * @return void
     */
    public function setVersion(?int $value): void
    {
        $this->setData('version', $value);
    }

    /** @return string|null */
    public function getTitle(): ?string
    {
        return $this->_get('title');
    }

    /**
     * @param string|null $value
     * @return void
     */
    public function setTitle(?string $value): void
    {
        $this->setData('title', $value);
    }

    /** @return string|null */
    public function getSlug(): ?string
    {
        return $this->_get('slug');
    }

    /**
     * @param string|null $value
     * @return void
     */
    public function setSlug(?string $value): void
    {
        $this->setData('slug', $value);
    }

    /** @return string|null */
    public function getTranslationKey(): ?string
    {
        return $this->_get('translation_key');
    }

    /**
     * @param string|null $value
     * @return void
     */
    public function setTranslationKey(?string $value): void
    {
        $this->setData('translation_key', $value);
    }

    /** @return string|null */
    public function getExcerpt(): ?string
    {
        return $this->_get('excerpt');
    }

    /**
     * @param string|null $value
     * @return void
     */
    public function setExcerpt(?string $value): void
    {
        $this->setData('excerpt', $value);
    }

    /** @return string|null */
    public function getBody(): ?string
    {
        return $this->_get('body');
    }

    /**
     * @param string|null $value
     * @return void
     */
    public function setBody(?string $value): void
    {
        $this->setData('body', $value);
    }

    /** @return string|null */
    public function getImage(): ?string
    {
        return $this->_get('image');
    }

    /**
     * @param string|null $value
     * @return void
     */
    public function setImage(?string $value): void
    {
        $this->setData('image', $value);
    }

    /** @return string|null */
    public function getImageAlt(): ?string
    {
        return $this->_get('image_alt');
    }

    /**
     * @param string|null $value
     * @return void
     */
    public function setImageAlt(?string $value): void
    {
        $this->setData('image_alt', $value);
    }

    /** @return string|null */
    public function getStatus(): ?string
    {
        return $this->_get('status');
    }

    /**
     * @param string|null $value
     * @return void
     */
    public function setStatus(?string $value): void
    {
        $this->setData('status', $value);
    }

    /** @return string|null */
    public function getPublishAt(): ?string
    {
        return $this->_get('publish_at');
    }

    /**
     * @param string|null $value
     * @return void
     */
    public function setPublishAt(?string $value): void
    {
        $this->setData('publish_at', $value);
    }

    /** @return string|null */
    public function getExpireAt(): ?string
    {
        return $this->_get('expire_at');
    }

    /**
     * @param string|null $value
     * @return void
     */
    public function setExpireAt(?string $value): void
    {
        $this->setData('expire_at', $value);
    }

    /** @return bool|null */
    public function getFeatured(): ?bool
    {
        return $this->_get('featured');
    }

    /**
     * @param bool|null $value
     * @return void
     */
    public function setFeatured(?bool $value): void
    {
        $this->setData('featured', $value);
    }

    /** @return bool|null */
    public function getAllowComments(): ?bool
    {
        return $this->_get('allow_comments');
    }

    /**
     * @param bool|null $value
     * @return void
     */
    public function setAllowComments(?bool $value): void
    {
        $this->setData('allow_comments', $value);
    }

    /** @return string|null */
    public function getMetaTitle(): ?string
    {
        return $this->_get('meta_title');
    }

    /**
     * @param string|null $value
     * @return void
     */
    public function setMetaTitle(?string $value): void
    {
        $this->setData('meta_title', $value);
    }

    /** @return string|null */
    public function getMetaDescription(): ?string
    {
        return $this->_get('meta_description');
    }

    /**
     * @param string|null $value
     * @return void
     */
    public function setMetaDescription(?string $value): void
    {
        $this->setData('meta_description', $value);
    }

    /** @return bool|null */
    public function getNoindex(): ?bool
    {
        return $this->_get('noindex');
    }

    /**
     * @param bool|null $value
     * @return void
     */
    public function setNoindex(?bool $value): void
    {
        $this->setData('noindex', $value);
    }

    /** @return string|null */
    public function getCanonical(): ?string
    {
        return $this->_get('canonical');
    }

    /**
     * @param string|null $value
     * @return void
     */
    public function setCanonical(?string $value): void
    {
        $this->setData('canonical', $value);
    }

    /** @return int[]|null */
    public function getStoreIds(): ?array
    {
        return $this->_get('store_ids');
    }

    /**
     * @param int[]|null $value
     * @return void
     */
    public function setStoreIds(?array $value): void
    {
        $this->setData('store_ids', $value);
    }

    /** @return int[]|null */
    public function getGroupIds(): ?array
    {
        return $this->_get('group_ids');
    }

    /**
     * @param int[]|null $value
     * @return void
     */
    public function setGroupIds(?array $value): void
    {
        $this->setData('group_ids', $value);
    }

    /** @return int[]|null */
    public function getRelatedIds(): ?array
    {
        return $this->_get('related_ids');
    }

    /**
     * @param int[]|null $value
     * @return void
     */
    public function setRelatedIds(?array $value): void
    {
        $this->setData('related_ids', $value);
    }

    /** @return int|null */
    public function getPart(): ?int
    {
        return $this->_get('part');
    }

    /**
     * @param int|null $value
     * @return void
     */
    public function setPart(?int $value): void
    {
        $this->setData('part', $value);
    }

    /** @return string|null */
    public function getReviewAt(): ?string
    {
        return $this->_get('review_at');
    }

    /**
     * @param string|null $value
     * @return void
     */
    public function setReviewAt(?string $value): void
    {
        $this->setData('review_at', $value);
    }

    /** @return string|null */
    public function getNotes(): ?string
    {
        return $this->_get('notes');
    }

    /**
     * @param string|null $value
     * @return void
     */
    public function setNotes(?string $value): void
    {
        $this->setData('notes', $value);
    }

    /** @return string|null */
    public function getCreatedAt(): ?string
    {
        return $this->_get('created_at');
    }

    /** @return string|null */
    public function getUpdatedAt(): ?string
    {
        return $this->_get('updated_at');
    }

    /** @return int|null */
    public function getViews(): ?int
    {
        return $this->_get('views');
    }

    /** @return int|null */
    public function getLikes(): ?int
    {
        return $this->_get('likes');
    }

    /** @return int[]|null */
    public function getCategories(): ?array
    {
        return $this->_get('categories');
    }

    /**
     * @param int[]|null $value
     * @return void
     */
    public function setCategories(?array $value): void
    {
        $this->setData('categories', $value);
    }

    /** @return int[]|null */
    public function getAuthors(): ?array
    {
        return $this->_get('authors');
    }

    /**
     * @param int[]|null $value
     * @return void
     */
    public function setAuthors(?array $value): void
    {
        $this->setData('authors', $value);
    }

    /** @return int[]|null */
    public function getTags(): ?array
    {
        return $this->_get('tags');
    }

    /**
     * @param int[]|null $value
     * @return void
     */
    public function setTags(?array $value): void
    {
        $this->setData('tags', $value);
    }

    /** @return int[]|null */
    public function getSeries(): ?array
    {
        return $this->_get('series');
    }

    /**
     * @param int[]|null $value
     * @return void
     */
    public function setSeries(?array $value): void
    {
        $this->setData('series', $value);
    }

    /** @return string[]|null */
    public function getSkus(): ?array
    {
        return $this->_get('skus');
    }

    /**
     * @param string[]|null $value
     * @return void
     */
    public function setSkus(?array $value): void
    {
        $this->setData('skus', $value);
    }

    /** @return \KramKit\Blog\Api\Data\Article */
    public function withStatistics(string $createdAt, string $updatedAt, int $views, int $likes): self
    {
        $this->setData('created_at', $createdAt);
        $this->setData('updated_at', $updatedAt);
        $this->setData('views', $views);
        $this->setData('likes', $likes);
        return $this;
    }
}
