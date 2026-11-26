<?php

namespace d3yii2\d3labels\components;

use d3system\dictionaries\SysModelsDictionary;
use d3yii2\d3backupmodules\components\SqlDump;
use d3yii2\d3backupmodules\components\SqlDumpExtensionInterface;
use yii\db\Query;

/**
 * Labels of the archived records for the SQL data backup (d3yii2/d3backupmodules).
 *
 * For every table:
 *  - sys_models.id of the table - all rows with sys_models.table_name = table
 *    (one table can have several model classes, e.g. inv_invoice: InvInvoice
 *    and InvInvoiceForm);
 *  - d3l_definition: definitions of these models with sys_company_id IS NULL
 *    (common) or = the system company;
 *  - d3l_label, d3l_label_history: labels of the records (model_record_id)
 *    with these definitions;
 *  - d3l_time_bomb: time bombs of the records (record_id) with these definitions.
 *
 * As SQL dump extension (CommandRunner::$sqlDumpExtensions) - labels of all
 * records written to the data backup, for every table that has label
 * definitions at backup time:
 *  'sqlDumpExtensions' => ['d3yii2\d3labels\components\D3LabelsBackup']
 *  - begin(): SqlDump::$trackTables = tables with definitions (common or
 *    of the company); d3l_* tables are not tracked;
 *  - end(): for every tracked table with written rows one query per d3l_*
 *    table: record ids as sub query SqlDump::getWrittenQuery() (table + the
 *    conditions the rows were written with) - no id lists.
 * Do not call sqlDump() in the backup components then - the rows would repeat.
 *
 * Direct use: D3LabelsBackup::sqlDump($dump, $sysCompanyId, ['inv_invoice' => $ids]);
 * once per dump with all tables (a table given twice would duplicate rows).
 */
class D3LabelsBackup implements SqlDumpExtensionInterface
{
    /**
     * @var int record ids in one label query (size of the IN list)
     */
    public static int $chunkSize = 1000;

    /**
     * Tracks the written rows of all tables that have label definitions
     * (sys_company_id IS NULL or = the company) - SqlDump::$trackTables
     */
    public static function begin(SqlDump $dump, int $sysCompanyId): void
    {
        $modelIds = (new Query())
            ->select('model_id')
            ->distinct()
            ->from('d3l_definition')
            ->where([
                'or',
                ['sys_company_id' => null],
                ['sys_company_id' => $sysCompanyId],
            ])
            ->column();
        $tableNames = SysModelsDictionary::getTableNameList();
        foreach ($modelIds as $modelId) {
            $tableName = $tableNames[(int)$modelId] ?? null;
            if (!$tableName || $tableName === '-' || strpos($tableName, 'd3l_') === 0) {
                continue;
            }
            $dump->trackTables[$tableName] = true;
        }
    }

    /**
     * Labels of all written rows of the tracked tables: record ids as sub query
     * (table + conditions of the written rows)
     */
    public static function end(SqlDump $dump, int $sysCompanyId): void
    {
        $tableNames = SysModelsDictionary::getTableNameList();
        foreach ($dump->getWrittenTables() as $tableName) {
            $recordIds = $dump->getWrittenQuery($tableName);
            $sysModelIds = array_keys($tableNames, $tableName, true);
            if ($recordIds && $sysModelIds) {
                self::sqlDumpTable($dump, $sysCompanyId, $sysModelIds, $recordIds);
            }
        }
    }

    /**
     * Labels are dumped for every table separately, record ids in chunks of
     * $chunkSize - keeps the queries small. Rows of different tables do not
     * overlap (a definition belongs to one model), so the same d3l_* table can
     * get several INSERT blocks without duplicates.
     *
     * @param SqlDump $dump
     * @param int $sysCompanyId
     * @param array $records [tableName => [recordId, ...], ...]
     */
    public static function sqlDump(SqlDump $dump, int $sysCompanyId, array $records): void
    {
        $tableNames = SysModelsDictionary::getTableNameList();
        foreach ($records as $tableName => $ids) {
            if (!$ids) {
                continue;
            }
            if (!$sysModelIds = array_keys($tableNames, $tableName, true)) {
                continue;
            }
            self::sqlDumpTable($dump, $sysCompanyId, $sysModelIds, array_values(array_unique($ids)));
        }
    }

    /**
     * Definitions and labels of one table
     *
     * @param SqlDump $dump
     * @param int $sysCompanyId
     * @param int[] $sysModelIds sys_models.id of the table
     * @param array|Query $ids record ids: list (in chunks) or sub query (one query per d3l_* table)
     */
    private static function sqlDumpTable(SqlDump $dump, int $sysCompanyId, array $sysModelIds, $ids): void
    {
        $definitionCondition = self::definitionCondition($sysModelIds, $sysCompanyId);
        $dump->table('d3l_definition', $definitionCondition);
        $definitionIds = (new Query())
            ->select('id')
            ->from('d3l_definition')
            ->where($definitionCondition);
        $chunks = $ids instanceof Query ? [$ids] : array_chunk($ids, max(1, self::$chunkSize));
        foreach ($chunks as $chunk) {
            $dump->table('d3l_label', [
                'definition_id' => $definitionIds,
                'model_record_id' => $chunk,
            ]);
            $dump->table('d3l_label_history', [
                'definition_id' => $definitionIds,
                'model_record_id' => $chunk,
            ]);
            $dump->table('d3l_time_bomb', [
                'definition_id' => $definitionIds,
                'record_id' => $chunk,
            ]);
        }
    }

    /**
     * Definitions of the models: common (sys_company_id IS NULL) and the company's
     *
     * @param int[] $sysModelIds
     * @param int $sysCompanyId
     * @return array Yii where condition
     */
    private static function definitionCondition(array $sysModelIds, int $sysCompanyId): array
    {
        return [
            'and',
            ['model_id' => $sysModelIds],
            [
                'or',
                ['sys_company_id' => null],
                ['sys_company_id' => $sysCompanyId],
            ],
        ];
    }
}
