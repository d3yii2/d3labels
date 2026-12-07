# d3labels — labels, notes and record references for any model

Read `AGENTS.md` in the app root first. This file adds module-specific rules and
overrides it only where explicitly stated.

## Purpose
Attaches labels (badges), notes and typed references to records of any
ActiveRecord model. A model is identified by `sys_models.id`
(`d3system\dictionaries\SysModelsDictionary::getIdByClassName()`), a record by
its id. Used by many modules in several systems — keep everything generic.

## Boundaries
- Owns DB tables: `d3l_definition`, `d3l_label`, `d3l_label_history`,
  `d3l_time_bomb`, `d3l_notes`, `d3l_ref_def`, `d3l_ref_records`.
- Depends on: `d3yii2/d3system` (SysModelsDictionary, `sys_models`, exceptions,
  ThBadge), optionally `d3yii2/d3backupmodules` (`SqlDump` for `D3LabelsBackup`).
- Must NOT reference host-app namespaces (`ea\app`, ...) or data-module classes
  (`d3modules\*`). The labelled model class is always passed in.

## Data model
- `d3l_definition` — label type: `model_id` → `sys_models.id`, `sys_company_id`
  (NULL = common for all companies), `code` (char 20, used in code), `label`,
  `collor` (sic), `icon`, `action_class`, `action_method`.
- `d3l_label` — label on a record: `definition_id`, `model_record_id` (no FK to
  the model table), `user_id`, `time`, `notes`. No `sys_company_id` — the company
  scope comes from the definition.
- `d3l_label_history` — `definition_id`, `model_record_id`, `model_id`,
  `action` (Added / Droped / Canceled / Exploded), `user_id`, `time`, `notes`.
- `d3l_time_bomb` — delayed label action: `definition_id`, `record_id`,
  `explode_time`, `status` (Active / Canceled / Exploded).
- `d3l_notes` — `model_id`, `model_record_id`, `notes`, `user_id`, `time`.
- `d3l_ref_def`, `d3l_ref_records` — typed record references, see
  `doc/references.md` and `claude/skills/d3labels-ref/SKILL.md`.
- Column sizes: `sys_models.id` and `d3l_definition.model_id` are `tinyint
  unsigned` (max 255 model classes), `d3l_definition.id` `smallint unsigned`,
  `model_record_id` `bigint`.
- One table can have several `sys_models` rows (one per model class, e.g.
  `inv_invoice`: `InvInvoice`, `InvInvoiceForm`). Code that works by table name
  must use all of them.

## Public API — do not break
Used by data modules in several systems:
- `logic\D3Label` — `attach()`, `attachByModelCode()`, `detach()`,
  `detachByModelCode()`, `getAttachedLabel*()`, `getAll*()`.
- `logic\D3Definition` — create definitions in migrations (`setLabel/Color/Code/
  Icon/CompanyId`, `save()`), `logic\D3LabelMaintenance::removeLabel()`.
- `dictionaries\D3lDefinitionDictionary` — `getList($sysCompanyId, $modelClass)`
  (common + company definitions), `findByCodeModel*()`, `rowlList()`, `clearCache()`.
- `components\*Action`, `D3LabelAccess`, `D3LabelColumn`, `QuerySearch` — wired
  in host controllers, grids and search models (see README).
- Widgets `D3LabelCreate`, `D3LabelList`, `D3LabelView`, `D3NoteColumn`,
  `D3NoteView`, `D3RefList`; view sets `views`, `views-argon`, `views-tabler`
  (keep the same params in all of them).
- `D3lRefRecords::createRef()/findAllRef()/findByModel()`, `D3lRefDefDictionary`.
- `components\D3LabelsBackup::sqlDump()`, `begin()`, `end()`, `$chunkSize`.
New public properties/params need a safe default. `Module.php` has no properties.

## Backup — `components\D3LabelsBackup`
SQL dump extension of d3backupmodules (`SqlDumpExtensionInterface`, configured in
`CommandRunner::$sqlDumpExtensions`) — labels can be defined for any table at any
time, so labels are added for all written rows of every table:
- `begin()`: `SqlDump::$trackTables` = tables (`sys_models.table_name`) of the
  models with definitions `sys_company_id IS NULL` or = company; not `d3l_*`, not `-`;
- `end()`: for every tracked table with written rows — definitions + `d3l_label`,
  `d3l_label_history`, `d3l_time_bomb` with the record ids as sub query
  `SqlDump::getWrittenQuery($table)` (table + conditions of the written rows).
Backup components must not call it (rows would repeat).

Direct use `D3LabelsBackup::sqlDump(SqlDump $dump, int $sysCompanyId, [table => ids])`:
- `sys_models.id` = all rows with `table_name` = table
  (`SysModelsDictionary::getTableNameList()`);
- `d3l_definition` with these `model_id` and `sys_company_id IS NULL` or = company;
- `d3l_label`, `d3l_label_history` (by definition, `model_record_id`),
  `d3l_time_bomb` (by definition, `record_id`).
Each table is dumped separately, record ids in chunks of `$chunkSize` (1000) to
keep the queries small; rows of different tables do not overlap. Give each table
only once per dump. `d3l_notes` and `d3l_ref_records` are not included.

## Rules
- Resolve model ids with `SysModelsDictionary` (it registers a missing class),
  never hard code `sys_models.id`.
- Company scope: a definition with `sys_company_id` NULL is visible to every
  company; always filter `sys_company_id IS NULL OR = :company`.
- Changes of definitions → `D3lDefinitionDictionary::clearCache()`.
- Label attach/detach writes `d3l_label_history` — keep it in the same place
  when adding new attach paths.

## Structure
- `logic/` — business logic (D3Label, D3Definition, D3LabelBulk, D3LabelList,
  D3LabelMaintenance, D3Note)
- `dictionaries/` — cached lookup lists
- `components/` — controller actions, access helper, grid column, search, backup
- `widgets/` + `views*/` — UI
- `models/base/*`, `gii/*.json` — GENERATED by Gii; extend subclasses in `models/`
- `migrations/` — schema; `doc/` — DB schema, references
- `claude/skills/d3labels-ref/` — skill for adding record references
- `claude/skills/d3labels-grid/` — skill for adding labels to a model's index/view screens

## Namespace
Classes use `d3yii2\d3labels\...` (loaded through the Yii alias `@d3yii2`).
The `composer.json` psr-4 key `d3labels\\` is legacy — do not use it for new classes.

## Translations
`Yii::t('d3labels', …)`, `messages/lv`, `messages/ru` (`d3labels.php`,
`d3labels-colors.php`). App config category `d3labels*`.

## Migrations
Add to this module's `migrations/`. Never edit an applied migration.
New label definitions of other modules belong to those modules' migrations
(`D3Definition`), not here.

## Compatibility
Must work on PHP 7.4 (app runs on 8.4) — see app `AGENTS.md`.

## Git
Separate repository (github.com/d3yii2/d3labels). Commit inside
`vendor/d3yii2/d3labels` (branch `master`), not in the app repo.
