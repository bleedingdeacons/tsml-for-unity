<?php

declare(strict_types=1);

namespace TsmlForUnity\Locations;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use Exception;
use TsmlForUnity\Repositories\AbstractPostRepository;
use Unity\Locations\Interfaces\Location;
use Unity\Locations\Interfaces\LocationFactory;
use Unity\Locations\Interfaces\LocationRepository;

/**
 * TSML Location Repository
 *
 * Handles retrieval of Location entities from the WordPress database.
 * Save/update/delete operations are not implemented as locations are
 * typically managed by the TSML plugin.
 *
 * @extends AbstractPostRepository<Location>
 */
class TsmlLocationRepository extends AbstractPostRepository implements LocationRepository
{
    public function __construct(private readonly LocationFactory $factory)
    {
    }

    protected function postType(): string
    {
        return TsmlLocationFields::POST_TYPE;
    }

    protected function defaultArgs(): array
    {
        return array_merge(parent::defaultArgs(), [
            'orderby' => 'title',
            'order' => 'ASC',
        ]);
    }

    protected function hydrate(int $id): ?Location
    {
        return $this->factory->createFromSource($id);
    }

    public function findById(int $id): ?Location
    {
        return parent::findById($id);
    }

    public function findByValue(string $key, string $value): ?Location
    {
        return parent::findByValue($key, $value);
    }

    /**
     * {@inheritdoc}
     */
    public function findByCity(string $city): array
    {
        return $this->findAll([
            'meta_query' => [
                [
                    'key' => 'city',
                    'value' => $city,
                    'compare' => '=',
                ],
            ],
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function findByRegion(string $region): array
    {
        return $this->findAll([
            'tax_query' => [
                [
                    'taxonomy' => 'tsml_region',
                    'field' => 'name',
                    'terms' => $region,
                ],
            ],
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function save(Location $location): bool
    {
        throw new Exception('Save is not implemented - locations are managed by the TSML plugin');
    }

    /**
     * {@inheritdoc}
     */
    public function update(Location $location): bool
    {
        throw new Exception('Update is not implemented - locations are managed by the TSML plugin');
    }

    /**
     * {@inheritdoc}
     */
    public function delete(int $id): bool
    {
        throw new Exception('Delete is not implemented - locations are managed by the TSML plugin');
    }
}
