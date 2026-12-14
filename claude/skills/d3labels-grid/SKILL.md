---
name: d3labels-grid
description: "Add d3yii2/d3labels labels (birkas) to a model's screens in a D3/EA Yii2 app: attach/remove actions in the model controller, a settings page with D3LabelCreate, label_type filter in the search model and filter form, D3LabelColumn in the index grid and D3LabelList in the view. Use when asked to add labels / birkas / birku risinājumu to a screen or model."
argument-hint: "model: <ModelClass> index: <route> [settings: <controller-id>] [roles: <RoleClass,...>]"
---

# d3labels – labels on a model's index and view screens

## Input

```
/d3labels-grid model: <ModelClass> index: <route> [settings: <controller-id>] [roles: <RoleClass,...>]
```

Arguments: `$ARGUMENTS`

| Argument | Meaning | Example |
|----------|---------|---------|
| `model` | Labelled ActiveRecord class (the class the controller loads and the grid shows) | `cewood\cwmazapecapstrade\models\CwmpProduct` |
| `index` | Route of the grid screen; gives the module, controller, search model and views | `mazapecapstrade/product/index` |
| `settings` | Controller id for label definitions. Default: `<controller>-settings` (new controller) | `product-settings` |
| `roles` | Roles that may define labels and attach/remove them. Default: the roles that already open `index` | `MazaPecapstradeFullUserRole` |

Missing `model` or `index` → ask. A user may give an example screen ("like atlikumi/pack/index") –
read that controller/search/views first and copy its style.

Module README: `vendor/d3yii2/d3labels/README.md`, section "Add labels to a model screen (checklist)".

## How it works (do not re-derive)

- Definitions (`d3l_definition`) belong to a model class (`sys_models.id`, resolved by
  `SysModelsDictionary`) and a company (`sys_company_id`, NULL = common). Users create them on the
  settings page with `D3LabelCreate`, so **no migration** is needed. A fixed label used in code
  (code constant) is created by a migration of the data module with `logic\D3Definition`.
- Widgets post to the **current controller** (relative routes):
  - `D3LabelList` (view) → `d3labelsattach?defId=&modelId=`, `d3labelsremove?modelId=&labelId=`
  - `D3LabelCreate` (settings) → `d3labelscreate`, `d3labelsdefinitionedit`, `d3labelsdefinitionremove`

  So the actions must be in the controller that renders the widget, and in its access rules.
- `AttachAction`/`DeleteAction` load the record with `modelName::findOne()` and redirect back
  (`ru` or referrer). `modelName` must be the same class as the grid/view model – labels are stored
  per class, `CwmpProduct` labels are not visible on a `CwmpProductForm` record.
- Grid filter value `label_type`: definition id, or `!<id>` (option added by
  `filterNotAssignedLabel => true`) for records **without** the label. `QuerySearch::addFilter()`
  adds a LEFT JOIN on `d3l_label` + `DISTINCT`; empty value → no change.
- `D3LabelColumn` reads labels for all rows of the page in one query (`grid->dataProvider` or
  `dataProvider` option) – no N+1.

Bulk "Pievienot birku" for checked grid rows: skill `d3labels-bulk`.

## Steps

### 1. Read first
- The model controller (`behaviors()`, `actions()`, `findModel()`), its URL class in
  `controllers/urls/` if any, the search model (`search()`, `searchXls()`, `createQuery()`,
  `rules()`, `scenarios()`), views `index.php`, `_filter-fields.php`, `view.php`, `index-xls.php`.
- An existing settings controller of the same module (e.g. `PackSettingsController`) – reuse its
  pattern. Check `git status` of the module repo.

### 2. Model controller – attach/remove
```php
use d3yii2\d3labels\components\AttachAction;
use d3yii2\d3labels\components\DeleteAction;

// actions()
'd3labelsattach' => [
    'class' => AttachAction::class,
    'modelName' => Model::class,
],
'd3labelsremove' => [
    'class' => DeleteAction::class,
    'modelName' => Model::class,
],
```
Add `d3labelsattach`, `d3labelsremove` to the access rule of the roles that may change labels –
in `XxxUrl::accessRules()` if the controller uses a URL class, otherwise in `behaviors()`.

### 3. Settings controller – label definitions
New `controllers/<Name>SettingsController.php` + `controllers/urls/<Name>SettingsUrl.php`
(`BaseUrl`, the only source of its access rules), or add to an existing settings controller.
```php
class ProductSettingsController extends LayoutController
{
    public $menuRoute = '<module>/<controller>/index';   // keep the menu item active

    public function behaviors(): array
    {
        return ['access' => ['class' => AccessControl::class, 'rules' => ProductSettingsUrl::accessRules()]];
    }

    public function actions(): array
    {
        return [
            'd3labelscreate' => [
                'class' => CreateAction::class,
                'modelName' => Model::class,
                'sysCompanyId' => static function () {
                    return Yii::$app->SysCmp->getActiveCompanyId();
                },
            ],
            'd3labelsdefinitionedit' => ['class' => DefinitionEditAction::class],
            'd3labelsdefinitionremove' => [
                'class' => DefinitionDeleteAction::class,
                'modelName' => Model::class,
            ],
        ];
    }

    public function actionIndex(): string
    {
        return $this->render('labels');
    }
}
```
URL class rule actions: `index`, `d3labelscreate`, `d3labelsdefinitionedit`,
`d3labelsdefinitionremove`; method `urlIndex(): ?array { return $this->build('index', [], false); }`.

View `views/<name>-settings/labels.php`:
```php
$this->title = '<Title> birkas';
$this->setPageHeader($this->title);
$this->setPageIcon('tags');
$this->addPageButtons(ThReturnButton::widget(['link' => ['<controller>/index']]));
echo D3LabelCreate::widget([
    'modelClass' => Model::class,
    'sysCompanyId' => Yii::$app->SysCmp->getActiveCompanyId(),
]);
```
Tabler module (`views-tabler/` exists) → add the same file there with the Tabler return button.

### 4. Search model
```php
use d3yii2\d3labels\components\QuerySearch;

/** @var string|null d3labels definition id, '!<id>' - without this label */
public $label_type;

// rules()
[['label_type'], 'safe'],

// attributeLabels()
'label_type' => Yii::t('d3labels', 'Labels'),

// in the query builder shared by search() and searchXls() (e.g. createQuery())
QuerySearch::addFilter($query, $this->label_type, '`<table>`.`id`');
```
- If `scenarios()` returns `Model::scenarios()`, a missing rule means the filter is silently ignored.
- If `search()` builds a second (clone/count) query, add the filter there too
  (see `CwatPackSearch`).
- Chained `return self::find()->...` → assign to `$query`, add the filter, `return $query`.

### 5. Index view
```php
use d3yii2\d3labels\components\D3LabelColumn;

if ($settingsUrl = (new ProductSettingsUrl())->urlIndex()) {   // no button without access
    $this->setSettingButton($settingsUrl, 'Birkas');
}
// columns
[
    'class' => D3LabelColumn::class,
    'model' => $searchModel,
    'modelClass' => Model::class,
    'attribute' => 'label_type',
    'format' => 'raw',
    'filterNotAssignedLabel' => true,
    'label' => Yii::t('d3labels', 'Labels'),
    'sysCompanyId' => Yii::$app->SysCmp->getActiveCompanyId(),
],
```
Excel (`index-xls.php`) only if asked: create the column object with `dataProvider` and use
`renderForExcel($model)` (README, "Export to excel").

### 6. Filter form `_filter-fields.php`
```php
use d3yii2\d3labels\dictionaries\D3lDefinitionDictionary;

<?= $form->field($model, 'label_type')
    ->dropDownList(
        D3lDefinitionDictionary::getList(Yii::$app->SysCmp->getActiveCompanyId(), Model::class),
        ['prompt' => '-']
    )
    ->label(Yii::t('d3labels', 'Labels')) ?>
```

### 7. View
```php
use d3yii2\d3labels\widgets\D3LabelList;

<?= D3LabelList::widget([
    'sysCompanyId' => Yii::$app->SysCmp->getActiveCompanyId(),
    'model' => $model,
    //'readOnly' => !XxxUrl::canAction('d3labelsattach'),   // roles that only view
]) ?>
```
Put it in its own panel next to the details block (Blankon: `<div class="panel rounded shadow">
<div class="panel-body rounded-bottom">`).

### 8. Verify
- `php -l` on the changed files (php-checks MCP `php_lint` on the module folder).
- Browser (logged-in user with the role): settings button → create a label; view → attach and
  remove it; index → column shows the badge, column filter and filter form filter by label and by
  "without label"; Excel export still works.
- User without the settings role: no settings button, `product-settings/index` → 403.

### 9. Documentation and git
- Module README / `doc/*.md` if the module documents its screens (AGENTS.md "Documentation").
- Commit in the module repository (its own branch), not in the app repo; only on the user's request.

## Pitfalls
- `D3LabelCreate`'s edit dialog calls `d3labelsdefinitionedit` – forgetting it in actions/rules gives
  a 403/404 only when a definition is edited.
- `DefinitionDeleteAction` refuses common definitions (`sys_company_id` NULL) and definitions that
  are attached to records. A definition that was ever attached has `d3l_label_history` rows (FK) and
  can not be deleted either (SQL error as flash) – test with a throw-away label only if it may stay.
- `D3LabelList` showed attached labels as not attached on PHP 7.4 (PDO returns ids as strings) –
  fixed in the widget; if a view shows the label only in the "+" menu, check the d3labels version.
- Index rendered by several actions (`index`, `index-krasosana`, ...) shares the column and filter –
  labels are per model class, not per action.
