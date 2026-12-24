<?php
declare(strict_types=1);

namespace KramKit\Blog\Api\Data;

use Magento\Framework\Api\AbstractSimpleObject;

/** @api */
class Term extends AbstractSimpleObject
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

    /** @return string|null */
    public function getKind(): ?string
    {
        return $this->_get('kind');
    }

    /**
     * @param string|null $value
     * @return void
     */
    public function setKind(?string $value): void
    {
        $this->setData('kind', $value);
    }

    /** @return string|null */
    public function getName(): ?string
    {
        return $this->_get('name');
    }

    /**
     * @param string|null $value
     * @return void
     */
    public function setName(?string $value): void
    {
        $this->setData('name', $value);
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
    public function getDescription(): ?string
    {
        return $this->_get('description');
    }

    /**
     * @param string|null $value
     * @return void
     */
    public function setDescription(?string $value): void
    {
        $this->setData('description', $value);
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
    public function getLink(): ?string
    {
        return $this->_get('link');
    }

    /**
     * @param string|null $value
     * @return void
     */
    public function setLink(?string $value): void
    {
        $this->setData('link', $value);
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

    /** @return int|null */
    public function getParentId(): ?int
    {
        return $this->_get('parent_id');
    }

    /**
     * @param int|null $value
     * @return void
     */
    public function setParentId(?int $value): void
    {
        $this->setData('parent_id', $value);
    }

    /** @return int|null */
    public function getPosition(): ?int
    {
        return $this->_get('position');
    }

    /**
     * @param int|null $value
     * @return void
     */
    public function setPosition(?int $value): void
    {
        $this->setData('position', $value);
    }

    /** @return bool|null */
    public function getEnabled(): ?bool
    {
        return $this->_get('enabled');
    }

    /**
     * @param bool|null $value
     * @return void
     */
    public function setEnabled(?bool $value): void
    {
        $this->setData('enabled', $value);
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
}
