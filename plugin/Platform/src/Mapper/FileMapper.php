<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Platform\Mapper;

use Hyperf\Database\Model\Builder;
use Hyperf\Database\Model\Model;
use Library\CoreMapper;
use Platform\Model\PlatformFile;

/**
 * 平台文件数据访问。
 *
 * 负责查询、分页和数据范围，只由对应 Service 调用。不承载业务流程。
 */
final class FileMapper extends CoreMapper
{
    /**
     * @param string $model 文件模型类
     */
    public function __construct(
        protected string $model = PlatformFile::class
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function getStatistics(array $params = []): array
    {
        $query = $this->makeStatsQuery($params, true);

        return [
            'total' => (int)$query->clone()->count(),
            'today_uploaded' => $this->countToday($query),
            'total_size_byte' => (int)$query->clone()->sum('size_byte'),
            'by_scene' => $this->pluckGroupedCounts($query, 'scene'),
            'by_driver' => $this->pluckGroupedCounts($query, 'driver'),
            'by_storage_mode' => $this->pluckGroupedCounts($query, 'storage_mode'),
        ];
    }

    /**
     * 过滤查询条件.
     */
    protected function handleSearch(Builder $query, array $params): Builder
    {
        return _query($query, $params)
            ->like('origin_name,hash,storage_path,object_name,mime_type,remark')
            ->equal('scene,driver,storage_mode,suffix')
            ->dateBetween('created_at')
            ->getQuery();
    }

    /**
     * @param array<int, array<string, mixed>|Model> $items
     * @return array<int, array<string, mixed>>
     */
    protected function handleListItems(array $items, array $params = []): array
    {
        return array_map(static function ($item): array {
            $row = is_array($item) ? $item : $item->toArray();
            if ($item instanceof PlatformFile) {
                $deletedAt = $item->deleted_at;
                $row['deleted_at'] = $deletedAt instanceof \DateTimeInterface ? $deletedAt->format('Y-m-d H:i:s') : null;
            } else {
                $row['deleted_at'] = $row['deleted_at'] ?? null;
            }
            return $row;
        }, $items);
    }
}
