---
name: d3labels-bulk
description: "Add bulk label attach (Pievienot birku \"...\" in the grid's bulk action list) to a Yii2 Blankon grid that already shows d3labels labels, with d3yii2/d3labels D3LabelBulk. Use when asked for bulk birkas / masveida birku pievienošanu / add a label to checked rows."
argument-hint: "index: <route> [model: <ModelClass>]"
---

# d3labels – bulk "Pievienot birku" on a grid

## Input

```
/d3labels-bulk index: <route> [model: <ModelClass>]
```

Arguments: `$ARGUMENTS`

| Argument | Meaning | Example |
|----------|---------|---------|
| `index` | Grid route; gives module, controller and view | `atlikumi/pack/index` |
| `model` | Labelled ActiveRecord class. Default: the model of the controller's `findModel()` | `cewood\cwatlikumi\models\CwatPack` |

Prerequisite: the screen already has labels (definitions, `D3LabelColumn`, attach/remove actions).
If not, do `/d3labels-grid` first. Without definitions for the model and company the list is empty and
the grid simply shows no label actions.

Reference implementations (Cewood):
- `vendor/cewood/cwatlikumi/controllers/PackController.php` (`atlikumi/pack/index`, 2026-12) – **preferred**:
  the label is attached in the POST of `actionBulk()`, ids are checked against the table.
- `vendor/cewood/cwstore/controllers/PackController.php` (`cwstore/pack/index`) – older: `actionBulk()`
  redirects to GET `bulk-label?action=&selection[]=` which writes. Don't copy the GET write.

## How it works (do not re-derive)

- `d3yii2\d3labels\logic\D3LabelBulk` (`modelClassName`, `sysCompanyId`, `userId`):
  - `list()` → `['label-<definitionId>' => 'Pievienot birku "<label>"']` for the model's definitions of the
    company (`D3lDefinitionDictionary::getList()`); merge it into the grid's `$bulkActions`.
  - `isBulkAction($action)` – the key is one of `list()` (so a definition of another company/model is refused).
  - `processBulkAction($action, $ids)` → `D3Label::attach()` per id, returns the count. Already attached by the
    same user = skipped silently (no unique key on `d3l_label`, a label attached by another user can be
    duplicated – library behaviour).
  - `successMessage()`, `nothingAddedMessage()` – translated in `d3labels` (lv exists).
- The grid's bulk form (`ThGridViewBulk` / `ThGridBulk`) posts `action` and `selection[]` to `bulk` of the
  grid controller. Nothing to change in the view if it already renders `$bulkActions`.
- No migration, no new route, no new access rule: `bulk` is already allowed for the roles of the grid.

## Steps

1. **Read** the grid controller (`actionIndex`, `actionBulk`, `actions()` for `d3labelsattach`), its URL class
   (`controllers/urls/*Url.php`) access rule for `bulk`, and the index view (`bulkActions` passed to the bulk
   widget, also in the Pjax `renderPartial`). Check the module's `AGENTS.md` PHP version. Work branch (`/d3-branch`).
2. **Controller** – property + factory:
   ```php
   use d3yii2\d3labels\logic\D3LabelBulk;

   /** @var D3LabelBulk|null */
   private ?D3LabelBulk $d3LabelBulk = null;

   private function getLabelBulk(): D3LabelBulk
   {
       if ($this->d3LabelBulk === null) {
           $this->d3LabelBulk = new D3LabelBulk([
               'modelClassName' => Model::class,
               'sysCompanyId' => Yii::$app->SysCmp->getActiveCompanyId(),
               'userId' => Yii::$app->user->id,
           ]);
       }
       return $this->d3LabelBulk;
   }
   ```
3. **actionIndex** – after the existing actions, for the same roles that see the other bulk actions
   (keep any existing `user->can()` condition around it):
   ```php
   $bulkActions = array_merge($bulkActions, $this->getLabelBulk()->list());
   ```
   Pass `$bulkActions` to both `render` and `renderPartial`.
4. **actionBulk** – before the `switch`/`if` chain of the other actions (unknown keys there throw):
   ```php
   if ($this->getLabelBulk()->isBulkAction($action)) {
       return $this->bulkLabel($action, (array)$request->post('selection', []));
   }
   ```
   ```php
   private function bulkLabel(string $action, array $selection): Response
   {
       $ids = array_filter(array_map('intval', $selection));
       if ($ids) {
           // only existing rows; add the company condition if the table has sys_company_id
           $ids = Model::find()->select('id')->where(['id' => $ids])->column();
       }
       if (!$ids) {
           FlashHelper::addWarning('Atzīmējiet ierakstus un izvēlieties darbību');
           return $this->redirect(['index']);
       }
       $labelBulk = $this->getLabelBulk();
       try {
           if ($cnt = $labelBulk->processBulkAction($action, $ids)) {
               FlashHelper::addSuccess($labelBulk->successMessage($action, $cnt));
           } else {
               FlashHelper::addWarning($labelBulk->nothingAddedMessage($action));
           }
       } catch (Throwable $e) {
           // processException logs too - no extra Yii::error
           FlashHelper::processException($e, null, 'Bulk label ' . $action . ', rows: ' . count($ids));
       }
       return $this->redirect(['index']);
   }
   ```
   `actionBulk()` must stay POST-only for writes: a GET (reload, restored tab) without `action`/`selection`
   redirects to index with a warning, never throws (Sentry "No found action in POST").
5. **Verify**
   - `php -l` (php-checks MCP `php_lint` on the controller).
   - DB (read-only): definitions of the model –
     `SELECT d.id,d.sys_company_id,d.label FROM d3l_definition d JOIN sys_models m ON m.id=d.model_id WHERE m.class_name LIKE '%<Model>'`.
   - Browser, user with the grid role (the developer signs in): bulk list shows `Pievienot birku "..."`; check
     2 rows → Apstrādāt → flash "Birka ... pievienota 2 ierakstiem", label column shows the badge, the column filter
     finds them; same action again → count without duplicates; nothing checked → warning, no error.
     Use a throw-away label definition or remove the test labels afterwards on the view (`d3labelsremove`).
6. **Docs and git** – module README/doc if it lists the screen's bulk actions; commit in the module repo on the
   work branch only when the developer asks; `/d3-mr`.

## Pitfalls

- Merging `list()` into `$bulkActions` only in `render` and not in the Pjax `renderPartial` → the actions vanish
  after filtering.
- Putting the label check after a `switch` with a throwing `default` → "Nedefinēts bulk action".
- Selection is user input: never pass it to `D3Label::attach()` unchecked (ids of other tables/companies).
- The success flash counts all checked rows, also those that already had the label ("pievienota 2 ierakstiem"
  on a repeat) – `processBulkAction()` behaviour, not a bug of the screen.
- The bulk `<select>` is `name="export-action"` outside the form; the widget JS copies it into `action` on
  "Izpildīt". In a browser test click the checkboxes, set the select, trigger jQuery `change`, click the button.
- `list()` queries definitions; call `getLabelBulk()` (cached instance), not `new D3LabelBulk` per call.
