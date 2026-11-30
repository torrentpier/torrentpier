<?php

/**
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

namespace TorrentPier\Tracy\Collectors;

use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Database\Capsule\Manager as Capsule;
use PDO;
use Throwable;

/**
 * Collects database query debug information from DatabaseDebugger and Eloquent
 */
class DatabaseCollector
{
    private ?array $cachedData = null;

    /**
     * Collect all database debug data
     * @throws BindingResolutionException
     */
    public function collect(): array
    {
        if ($this->cachedData !== null) {
            return $this->cachedData;
        }

        $data = [
            'servers' => [],
            'total_queries' => 0,
            'total_time' => 0.0,
            'legacy_count' => 0,
            'slow_count' => 0,
            'nette_count' => 0,
            'eloquent_count' => 0,
        ];

        $slowThreshold = \defined('SQL_SLOW_QUERY_TIME') ? SQL_SLOW_QUERY_TIME : 3.0;

        try {
            $db = DB();
            $serverName = $db->db_server;
            $debugger = $db->debugger;

            $serverData = [
                'name' => $serverName,
                'engine' => $db->engine,
                'version' => $db->server_version(),
                'database' => $db->selected_db,
                'host' => $db->db_server,
                'num_queries' => $db->num_queries,
                'total_time' => $db->sql_timetotal,
                'queries' => [],
                'legacy_queries' => $debugger->legacy_queries ?? [],
            ];

            // Check if an EXPLAIN collection is enabled via cookie
            $collectExplain = (bool)request()->cookies->get('tracy_explain');

            // Process individual queries
            foreach ($debugger->dbg ?? [] as $idx => $query) {
                $queryData = [
                    'id' => $idx,
                    'sql' => $query['sql'] ?? '',
                    'time' => $query['time'] ?? 0,
                    'source' => $query['src'] ?? 'unknown',
                    'file' => $query['file'] ?? '',
                    'line' => $query['line'] ?? '',
                    'info' => $query['info_plain'] ?? $query['info'] ?? '',
                    'is_legacy' => $query['is_legacy_query'] ?? false,
                    'is_nette' => $query['is_nette_explorer'] ?? false,
                    'mem_before' => $query['mem_before'] ?? 0,
                    'mem_after' => $query['mem_after'] ?? 0,
                    'is_slow' => ($query['time'] ?? 0) > $slowThreshold,
                    'explain' => null,
                ];

                // Collect EXPLAIN if enabled
                if ($collectExplain && $this->canExplain($queryData['sql'])) {
                    $queryData['explain'] = $this->explainQuery($queryData['sql']);
                }

                $serverData['queries'][] = $queryData;

                if ($queryData['is_legacy']) {
                    $data['legacy_count']++;
                }
                if ($queryData['is_slow']) {
                    $data['slow_count']++;
                }
                if ($queryData['is_nette']) {
                    $data['nette_count']++;
                }
            }

            $data['servers'][$serverName] = $serverData;
            $data['total_queries'] += $db->num_queries;
            $data['total_time'] += $db->sql_timetotal;
        } catch (Throwable) {
            // Database not available
        }

        // Collect Eloquent queries
        $this->collectEloquentQueries($data, $slowThreshold);

        $this->cachedData = $data;

        return $data;
    }

    /**
     * Get summary statistics for the tab display
     * @throws BindingResolutionException
     */
    public function getStats(): array
    {
        $data = $this->collect();

        return [
            'total_queries' => $data['total_queries'],
            'total_time' => $data['total_time'],
            'legacy_count' => $data['legacy_count'],
            'slow_count' => $data['slow_count'],
            'nette_count' => $data['nette_count'],
            'eloquent_count' => $data['eloquent_count'],
            'server_count' => \count($data['servers']),
            'explain_enabled' => (bool)request()->cookies->get('tracy_explain'),
        ];
    }

    /**
     * Collect Eloquent ORM queries
     * @throws BindingResolutionException
     */
    private function collectEloquentQueries(array &$data, float $slowThreshold): void
    {
        $eloquentQueries = EloquentCollector::getQueries();

        if (empty($eloquentQueries)) {
            return;
        }

        // Check if an EXPLAIN collection is enabled via cookie
        $collectExplain = (bool)request()->cookies->get('tracy_explain');

        $serverName = 'Eloquent ORM';
        $serverData = [
            'name' => $serverName,
            'engine' => 'Eloquent',
            'version' => '',
            'database' => '',
            'host' => '',
            'num_queries' => EloquentCollector::getCount(),
            'total_time' => EloquentCollector::getTotalTime(),
            'queries' => [],
            'legacy_queries' => [],
        ];

        foreach ($eloquentQueries as $idx => $query) {
            $isSlow = $query['time'] > $slowThreshold;

            $queryData = [
                'id' => $idx,
                'sql' => $query['sql'],
                'time' => $query['time'],
                'source' => $query['source'],
                'file' => $query['file'],
                'line' => $query['line'],
                'info' => '',
                'is_legacy' => false,
                'is_nette' => false,
                'is_eloquent' => true,
                'is_slow' => $isSlow,
                'explain' => null,
            ];

            // Collect EXPLAIN if enabled
            if ($collectExplain && $this->canExplain($query['sql'])) {
                $queryData['explain'] = $this->explainEloquentQuery($query['sql']);
            }

            $serverData['queries'][] = $queryData;

            if ($isSlow) {
                $data['slow_count']++;
            }
        }

        $data['servers'][$serverName] = $serverData;
        $data['total_queries'] += $serverData['num_queries'];
        $data['total_time'] += $serverData['total_time'];
        $data['eloquent_count'] = $serverData['num_queries'];
    }

    /**
     * Get EXPLAIN results for a query (Nette connection)
     */
    public function explainQuery(string $sql): ?array
    {
        try {
            $sql = $this->prepareExplainSql($sql);
            if ($sql === null) {
                return null;
            }

            $stmt = DB()->connection->getPdo()->query("EXPLAIN {$sql}");
            if ($stmt === false) {
                return null;
            }

            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Get EXPLAIN results for an Eloquent query
     */
    public function explainEloquentQuery(string $sql): ?array
    {
        try {
            if (!class_exists(Capsule::class)) {
                return null;
            }

            $connection = Capsule::connection();
            if ($connection === null) {
                return null;
            }

            $sql = $this->prepareExplainSql($sql);
            if ($sql === null) {
                return null;
            }

            $stmt = $connection->getPdo()->query("EXPLAIN {$sql}");
            if ($stmt === false) {
                return null;
            }

            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Prepare SQL for EXPLAIN (cleanup, convert UPDATE/DELETE to SELECT)
     */
    private function prepareExplainSql(string $sql): ?string
    {
        $sql = trim((string)preg_replace('#^\s*/\*.*?\*/\s*#s', '', $sql));

        if (preg_match('/^SELECT\b/i', $sql) !== 1) {
            return null;
        }

        return $sql;
    }

    /**
     * Reset cached data (for testing)
     */
    public function reset(): void
    {
        $this->cachedData = null;
    }

    /**
     * Check if query can be explained
     */
    private function canExplain(string $sql): bool
    {
        $sql = trim((string)preg_replace('#^\s*/\*.*?\*/\s*#s', '', $sql));

        return preg_match('/^SELECT\b/i', $sql) === 1;
    }
}
