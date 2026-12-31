# CrownFalcon business feature skill proposal

**Status — Future idea for discussion only.** `$create-business-feature` is a proposed development skill. The examples below describe a possible interface. No command, schema, template or feature has been added. This proposal leaves the current roadmap, nine workflow skills and architecture decisions unchanged.

[YAML conventions](#3-yaml-format-and-conventions) · [Examples](#4-complete-practical-examples) · [Plugin layout](#5-plugin-specification-organization) · [Stubs](#6-skill-structure-and-editable-stubs) · [Preview and edits](#7-preview-creation-and-modification) · [Synchronization](#8-synchronization-and-verification)

## 1. Purpose and design principles

CrownFalcon should let one developer launch several SaaS products from one maintained codebase. Each product uses the mandatory Core and selects reusable business plugins. A restaurant and a general ERP could share the same Customer feature. Creating a second product should not produce a second copy of Customer.

The goal is to describe a new feature once, see exactly what work it implies and get ordinary source files that the developer can understand, edit and debug. A later developer should be able to fix a Customer bug without installing the skill or finding the original conversation.

[Frappe DocTypes](https://docs.frappe.io/framework/user/en/basics/doctypes) inspired the idea of describing fields once. [Aureus Blog's PostResource](https://github.com/aureuserp/aureuserp/blob/master/plugins/webkul/blogs/src/Filament/Admin/Resources/PostResource.php) and its [resource documentation](https://devdocs.aureuserp.com/master/getting-started/resources/getting-started.html) illustrate how another project organizes forms around a resource. CrownFalcon would keep explicit migrations, business operations, queries and Livewire screens. The application would never read the development YAML to serve a request.

| What the developer wants to change | Where the change belongs |
|---|---|
| A feature's requirements | The owning plugin's YAML specification |
| The structure of future output | The relevant editable `.stub` file |
| Which outputs to preview, their names and destinations | The output contract in `SKILL.md` |
| Supported field types and checks | The shared schema, examples and validation checks |
| How the assistant reviews input | The skill instructions |
| A shipped feature | Its source and tests, with the specification updated when intent changes |

**Design test.** A developer should be able to trace a successful write and a denial, explain who owns the rule, and change it without reverse-engineering a generator. Each rule has one specification owner. Production runs ordinary code. Editing a stub never rewrites an existing feature.

**Decision needed before building.** The [architecture rules](Simplified%20Architecture%20Rules.md) explicitly avoid generic resource generators and automatic form builders. A skill that reviews a specification against existing examples is a smaller idea than one that renders whole features from templates. Review that boundary under [Decisions 01–03](features/step-3-simplified-architecture-and-core-reconstruction/decisions.md) before approving any generation capability. Moving a generator into a skill does not exempt it from the rules.

## 2. Feature types and ownership

Start with the business question. Use one file for a coherent responsibility, even when its implementation spans several files. A small resource can own its ordinary actions. Split an action out when it has independent rules, effects or callers.

| Fundamental type | What it owns | Example |
|---|---|---|
| `resource` | Stored fields, ordinary record operations and their permissions, listing and form requirements | Customer, product, employee |
| `operation` | An independent action's inputs, business rules, effects and standalone permission | Transfer stock, approve an invoice |
| `workflow` | Allowed states, transitions and transition permissions | Purchase order approval |
| `report` | Read access, filters, calculations, grouping and output requirements | Monthly sales |
| `custom` | A requirement that does not fit an existing template | Payroll calculation |

### When responsibilities meet

- **Customer and Orders.** Customer owns the meaning of `active`. Order creation owns the rule that inactive customers cannot receive new orders. Preserve historical order lookups. If Orders is absent, surface the pending requirement in the preview without inventing a plugin, blocking every customer lookup or adding a hidden hook.
- **Purchase orders and approval.** The resource owns ordinary edits. The workflow owns who can move an order from submitted to approved. A referenced operation owns additional approval conditions and effects. Simple transitions can stay entirely in the workflow. Section 4 shows both forms.
- **Inventory and reporting.** A dashboard can reuse a stock balance query. An approval workflow can call an existing stock adjustment operation. Neither needs to repeat the underlying calculation.

A reference identifies the owner during development. The application must enforce the rule through direct calls at every entry point, including direct Livewire actions and jobs. A permission name in YAML grants nothing.

## 3. YAML format and conventions

**Start small.** Specify the format version, feature name, type and plugin. Declare database ownership for data access and the table when owning a resource's storage. Add the type-specific facts needed for correctness. Omit empty optional sections. The following example describes a category without prescribing a screen layout.

```yaml
version: 1
feature:
  name: Category
  type: resource
  plugin: inventory
  database: tenant
  table: inventory_categories

fields:
  name: {type: string, required: true, length: 100}

operations:
  list: {permission: inventory.categories.view}
  create: {permission: inventory.categories.create}
  update: {permission: inventory.categories.update}
```

The preview could use established presentation conventions and disclose them. Omitting `delete` requests no delete action. Missing security, storage or business decisions cannot be filled with convenient defaults.

### Common vocabulary

| Key | Meaning |
|---|---|
| `version` | YAML format version, independent of application releases and migrations |
| `feature` | Business identity and owner. Verify plugin and type against the path. A database role such as `tenant` never selects a live connection. |
| `description` | Optional explanation of the desired outcome |
| `requires` | Optional capabilities to verify against the actual project, such as `inventory.product` |
| `rules` | Constraints and observable outcomes, including any order of events the business requires |
| `scenarios` | Representative examples with `given`, `input` and `expected` values |

Keep rules and scenarios together where they clarify each other. Preserve requirements such as approval before payment or all-or-nothing stock movements. Leave locking strategies, transaction APIs and other implementation decisions to source and review. The existing workflow owns general acceptance criteria. Avoid repeating a rule as an execution checklist, an acceptance item and a test transcript.

### Type-specific detail

| Type | Add when relevant |
|---|---|
| Resource | `fields`, `operations` with nested permissions and action-specific rules, `listing` and `form` |
| Operation | `inputs` and the required `permission`, unless a named workflow transition owns that permission |
| Workflow | `resource`, `states`, `transitions` with allowed origins, target, permission and optional operation reference |
| Report | `permission`, `filters`, `columns`, `group_by`, `presentation` and `exports` |
| Custom | Common vocabulary, domain examples and unresolved questions in the preview |

Describe field lengths, precision and states with structured values. Use plain language for nuanced rules. Scenarios may rely on stated fixture assumptions for irrelevant setup, such as valid product and warehouse IDs. Real calls still require every mandatory input. Never infer a successful permission check from missing scenario data.

### Input checks

Parse the changed YAML safely and reject duplicate keys, executable tags, embedded code, SQL fragments and arbitrary output paths. Keep credentials and real customer data out. Check the supported version, required values, allowed keys and types against the shared schema when available. Check field references, transition states, permission ownership and conflicting options separately. Flag unknown types and missing, circular or disallowed dependencies. A `requires` entry cannot install a plugin, create a feature or register anything at runtime.

## 4. Complete practical examples

These fictional examples show a potential format and its review questions. They do not establish approved product requirements. The output names illustrate responsibilities. Reuse existing code where it already covers the need.

### Resource — Customer

```yaml
version: 1
feature:
  name: Customer
  type: resource
  plugin: crm
  database: tenant
  table: crm_customers

fields:
  name:
    type: string
    length: 150
    required: true
  email:
    type: email
    length: 254
    nullable: true
    unique: true
  phone:
    type: string
    length: 30
    nullable: true
  active:
    type: boolean
    default: true

operations:
  list: {permission: crm.customers.view}
  view: {permission: crm.customers.view}
  create: {permission: crm.customers.create}
  update: {permission: crm.customers.update}

listing:
  columns: [name, email, phone, active]
  searchable: [name, email, phone]
  sortable: [name, email]
  filters: [active]

form:
  sections:
    - title: Customer information
      fields: [name, email, phone]
    - title: Settings
      fields: [active]

rules:
  - Trim email and treat a blank value as absent.
  - Compare supplied emails without regard to case within one tenant.
  - Allow multiple customers without an email.
```

Store phone numbers as text to preserve leading zeros. Each operation declares its permission once. The query owns the allowed columns, ordering, filters and result limits. A field appearing on a form conveys no write access. Section 7 shows the Customer preview, output inventory and verification cases.

A separate, hypothetical addition to the `operations` map shows how one action can grow. It does not change the requested Customer operations above.

```yaml
delete:
  permission: crm.customers.delete
  confirmation: true
  rules:
    - Customers with posted invoices cannot be deleted.
```

A confirmation prompt is a UI requirement. The operation must independently enforce permission and the invoice restriction. Preview must establish who can supply the invoice check and whether the dependency is allowed.

### Operation — Transfer stock

For the two scenarios below, test fixtures supply a permitted actor, an active product, distinct warehouses in the verified tenant and no reservations. The scenarios show only the quantities that vary.

```yaml
version: 1
feature:
  name: TransferStock
  type: operation
  plugin: inventory
  database: tenant
requires: [inventory.product, inventory.warehouse]
permission: inventory.stock.transfer

inputs:
  product_id: {type: integer, required: true}
  source_warehouse_id: {type: integer, required: true}
  destination_warehouse_id: {type: integer, required: true}
  quantity:
    type: decimal
    precision: 18
    scale: 4
    required: true
    minimum_exclusive: 0

rules:
  - Both warehouses must belong to the verified tenant and be different.
  - The product must be active.
  - Reserved inventory cannot be transferred.
  - The source must have sufficient available stock.
  - Move the requested quantity from source to destination without changing the total.
  - Record exactly one inventory movement per successful transfer.
  - Both balances and the movement change together or all remain unchanged.
  - Concurrent transfers cannot spend the same available units twice.

scenarios:
  - name: Successful stock transfer
    given: {source_quantity: 100, destination_quantity: 20}
    input: {quantity: 30}
    expected: {source_quantity: 70, destination_quantity: 50, movements: 1}
  - name: Insufficient stock
    given: {source_quantity: 10, destination_quantity: 20}
    input: {quantity: 30}
    expected: {outcome: rejected, source_quantity: 10, destination_quantity: 20, movements: 0}
```

**Expected output.** The preview could propose `TransferStock.php`, `TransferStockData.php`, `TransferStockResult.php` and `StockTransferRepository.php` with focused tests. Reuse existing balance storage and repository methods where suitable. Add a screen or migration only when the requirement calls for it.

**Implementation review.** Verify actor and permission, validate inputs and resolve both warehouses on the verified tenant connection. The operation owns the transaction. Review consistent lock ordering, rechecking availability, the debit, credit and movement record, and rollback if any write fails. Confirm an unauthorized request changes neither balance. Clarify what happens with a missing destination balance or a retried transfer. A future locking improvement should leave this YAML untouched if the outcomes stay the same.

### Workflow — Purchase order approval

The resource, workflow and optional operation could live together under `specs/PurchaseOrders/` as `purchase-order.resource.yaml`, `purchase-order-approval.workflow.yaml` and `approve-purchase-order.operation.yaml`. In this example only approval warrants its own operation specification.

```yaml
version: 1
feature:
  name: PurchaseOrderApproval
  type: workflow
  plugin: purchasing
  database: tenant
requires: [purchasing.purchase_order]
resource: PurchaseOrder
states: [draft, submitted, approved, rejected, cancelled]
transitions:
  submit:
    from: [draft]
    to: submitted
    permission: purchasing.orders.submit
  approve:
    from: [submitted]
    to: approved
    permission: purchasing.orders.approve
    operation: approve-purchase-order
  reject:
    from: [submitted]
    to: rejected
    permission: purchasing.orders.reject
  cancel:
    from: [draft, submitted]
    to: cancelled
    permission: purchasing.orders.cancel
rules:
  - Rejection requires a reason.
  - Approved orders cannot be edited.
  - Record every successful transition.
```

```text
Draft ──submit──► Submitted ──approve──► Approved
                      └───────reject───► Rejected
Draft or Submitted ───────────cancel───► Cancelled
```

The referenced `approve-purchase-order.operation.yaml` carries the independent approval rules.

```yaml
version: 1
feature:
  name: ApprovePurchaseOrder
  type: operation
  plugin: purchasing
  database: tenant
rules:
  - An employee cannot approve their own order.
  - The order must contain at least one item.
  - Approval must record the approver.
```

Resolve `operation` against the named sibling specification in this example. Preview both files together. The workflow's `approve` transition is the single owner of the permission. If the reference is missing or ambiguous, or no owner establishes access, stop the affected work. The server-side operation must check the permission and current state even when called directly. No runtime YAML lookup is involved.

**Expected output.** A status definition such as `PurchaseOrderStatus.php` and direct operations `SubmitPurchaseOrder.php`, `ApprovePurchaseOrder.php`, `RejectPurchaseOrder.php` and `CancelPurchaseOrder.php`. If approval already has an operation, reuse it. The workflow references the same business action. It should never create a second implementation or a runtime workflow engine.

A permitted reviewer approving another employee's submitted order changes the status and records one transition in the same transaction. Self-approval, approval of an empty order, rejection without a reason and approval after cancellation leave the status and transition history unchanged. Two reviewers racing to approve the same order must not both succeed. The preview must also identify existing edit paths that could bypass the approved-order restriction.

### Report — Monthly sales

```yaml
version: 1
feature:
  name: MonthlySalesReport
  type: report
  plugin: sales
  database: tenant
permission: sales.reports.monthly
filters: [date_from, date_to, customer_id, branch_id]
columns: [month, invoice_count, gross_sales, discounts, net_sales]
group_by: [month]
rules:
  - Include posted invoices only.
  - Exclude cancelled invoices.
  - Deduct posted credit notes.
  - Use the company's reporting timezone.
presentation:
  table: true
  chart: bar
exports: [csv, excel]
```

**Expected output.** A bounded `MonthlySalesQuery.php`, `MonthlySalesFilters.php`, `MonthlySalesRow.php`, a `MonthlySalesReport.php` screen and its view. Identify existing chart and export support before promising formats or suggesting dependencies. The report itself should not introduce record-editing operations.

The example deliberately leaves currency conversion, tax treatment, calculation of net sales and the month assigned to a credit note unresolved. Preview should surface those questions before producing totals. Once settled, test a month boundary in the company's timezone and compare table, chart and export results for the same filters. Deny a direct export without permission and exclude inaccessible branches even when supplied in a filter.

### Custom — Payroll calculation

```yaml
version: 1
feature:
  name: PayrollCalculation
  type: custom
  plugin: payroll
  database: tenant
description: >
  Calculate monthly employee salaries using attendance,
  allowances, deductions and applicable payroll rules.
requires: [hr.employee, hr.attendance]
```

**Expected output.** A preview from `preview.stub` listing verified dependencies, missing rules, representative pay examples needed and proposed ownership. This incomplete specification cannot establish a correct salary. A custom type has no default implementation template. Further work follows ordinary feature design and approval. If an approved output has no suitable stub, identify that gap before templating it.

## 5. Plugin specification organization

**Proposed convention.** Each plugin owns a `specs/` directory alongside `src/` and `tests/`. Mirror the spelling, casing and nesting of the business feature folders under `src/`, just as Core organizes its feature tests. Stop at the feature boundary. One specification can describe several classes, views and tests.

For example, a developer reading `src/Stock/Transfers/Actions/TransferStock.php` can go directly to `specs/Stock/Transfers/transfer-stock.operation.yaml`. Moving the PHP class out of `Actions/` leaves the specification in place.

```text
plugins/islamdev/inventory/
  src/
    Products/
    Categories/
    Warehouses/
    Stock/
      Receipts/
      Transfers/
        Actions/TransferStock.php
        StockTransferRepository.php
      Adjustments/
    Reports/
    Dashboard/
  specs/
    Products/product.resource.yaml
    Categories/category.resource.yaml
    Warehouses/warehouse.resource.yaml
    Stock/
      Receipts/receive-stock.operation.yaml
      Transfers/transfer-stock.operation.yaml
      Adjustments/
        adjust-stock.operation.yaml
        stock-adjustment-approval.workflow.yaml
    Reports/
      stock-balance.report.yaml
      inventory-valuation.report.yaml
    Dashboard/inventory-dashboard.custom.yaml
  tests/
    Feature/Stock/Transfers/TransferStockTest.php
```

### Keep specifications beside the plugin's code

- Use `specs/<feature path>/<business-name>.<type>.yaml` relative to the owning plugin. Use lowercase names with hyphens for filenames. Group related operations and workflows together, as in `Adjustments/` above.
- Follow the real source layout. If a plugin uses `src/StockTransfers/`, use `specs/StockTransfers/`. Avoid adding source folders just to fit the example. Skip technical folders such as `Actions/`, `Livewire/` and `Repositories/` and create no empty mirrors.
- Keep one version-controlled specification with the plugin that owns the behavior. Products that reuse that plugin share its specification. An industry-specific workflow belongs in the industry plugin and references the general capability through `requires`.
- Keep real business YAML in the plugin. The skill package holds only illustrative examples, schemas, instructions and reusable `.stub` files. Production never discovers or loads specifications.
- Pass the exact YAML path to the skill. Preview should show the owning plugin, feature path and affected outputs. If the path says Inventory but `feature.plugin` says Sales, report the mismatch before writing. For a new feature, show the proposed source folder for review.
- When the business feature moves or changes name, move its specification and check affected references and tests in the same reviewed change. A directory rename alone should never rename a table, permission or persisted identifier.

The Inventory dashboard uses `custom` until a dedicated type is justified. When business behavior changes, follow the feature path and its callers as described in section 8.

## 6. Skill structure and editable stubs

**Every repeatable output format belongs in a named `.stub` file.** This includes previews, source files, views and tests. Keep shared instructions, approved example references and the output contract in `SKILL.md`. The contract names each applicable stub and destination convention. Keep the content and layout in the stub itself. Avoid duplicating templates inside prompts or scripts.

### Proposed development-only layout

```text
create-business-feature/
  SKILL.md
  schema/
    feature.schema.json
  examples/
    resource.yaml
    operation.yaml
    workflow.yaml
    report.yaml
    custom.yaml
  stubs/
    shared/
      preview.stub
      migration.stub
      action.stub
      dto.stub
      repository.stub
      test.stub
    resource/
      list-component.stub
      form-component.stub
      list-view.stub
      table.stub
      form-view.stub
    workflow/
      status.stub
    report/
      query.stub
      report-view.stub
```

Start with the files needed for the trial. A type may use only shared stubs. Create, update, transfer and approval actions can share `action.stub` while their structure is genuinely alike. If sharing requires branches for each type, give the different output its own stub. Apply the same test to a detail view, list query, transition, report row or operation result. Avoid implicit overrides, directory scanning and template inheritance.

### Example — Control the list and the table

In this proposed `stubs/resource/list-view.stub`, the heading comes from the feature's translation key. The output contract pairs the list with `stubs/resource/table.stub` so the table layout is also editable.

```html
<section class="space-y-4">
    <h1>{{ __('[[heading_key]]') }}</h1>
    [[table]]
</section>
```

The table stub owns the repeated markup. Only the collection, row variable and reviewed field cells vary in this shortened example.

```html
<table>
    <tbody>
        @foreach ($[[collection]] as $[[row]])
            <tr>[[cells]]</tr>
        @endforeach
    </tbody>
</table>
```

For a single illustrated Customer column, the resulting Blade would be ordinary source.

```html
<section class="space-y-4">
    <h1>{{ __('crm::customers.title') }}</h1>
    <table>
        <tbody>
            @foreach ($customers as $customer)
                <tr><td>{{ $customer->name }}</td></tr>
            @endforeach
        </tbody>
    </table>
</section>
```

The placeholders illustrate the contract. They never accept executable strings from YAML. For a new layout, edit `list-view.stub` to change spacing or `table.stub` to change row structure. If a suitable shared Blade component already exists, reference it from the view stub and let the component own the markup. To change only the existing Customer screen, edit its Blade file. A shared change to shipped screens needs separate review.

### Trace each output to its source

| Input | Selected files under `stubs/` | Candidate destination within the feature |
|---|---|---|
| Customer list | `resource/list-view.stub` and `resource/table.stub` | `customers/list.blade.php` |
| Transfer stock | `shared/action.stub` | `TransferStock.php` |
| Approve transition | `shared/action.stub` if a new operation is needed | `ApprovePurchaseOrder.php` |
| Sales aggregation | `report/query.stub` | `MonthlySalesQuery.php` |
| Transfer scenarios | `shared/test.stub` | `TransferStockTest.php` |

A missing required stub, unresolved placeholder or conflicting destination blocks the affected output. The assistant should report the gap. An AI skill following stubs cannot promise byte-for-byte reproduction. A mechanical renderer would require a separate decision if exact reproduction became necessary.

## 7. Preview, creation and modification

### Read-only Customer preview

A possible future prompt is `$create-business-feature plugins/islamdev/crm/specs/Customers/customer.resource.yaml --preview`. Preview would be read-only. It should be useful even if the developer decides to write the feature by hand.

```text
Customer · CRM · tenant database
Requested     list, view, create, update
Excluded      delete, bulk import, order creation
Reuse check   inspect existing CRM features and shared controls
Data          crm_customers, four business fields, optional unique email
Access        three distinct capabilities, plus local panel admission
Rule owner    CRM owns email uniqueness
Dependency    order creation owns the inactive-customer restriction
Open choice   preserve original email casing or store normalized text?
Writes        none
```

With a real checkout the preview should list exact repository-relative paths, each marked **create**, **modify**, **reuse** or **conflict**. It should explain the purpose of each change, flag pre-existing edits and identify affected callers, tests and documentation. The following names illustrate what that inventory might contain. The approved feature layout would determine actual paths.

| Responsibility | Example editable output | Evidence expected |
|---|---|---|
| Tenant storage | CRM tenant migration and updated tenant diagram | Fresh installation, supported upgrade and database uniqueness checks |
| Validated input | `CustomerData.php` where typed data crosses a boundary | Required name, optional email, length limits and boolean defaults |
| Persistence | `CustomerRepository.php` and a bounded list query | Explicit verified connection, allowed ordering and tenant isolation |
| Business actions | `CreateCustomer.php` and `UpdateCustomer.php` | Permission checks, successful writes and unchanged state on denial |
| Read access | Customer list and detail operations | Local access enforced even on a direct request |
| Administration | Livewire list, detail and form components, Blade views and translations | Visible fields, validation feedback and protected direct actions |
| Integration | Explicit routes, capability declarations and navigation where needed | Accessible only in the intended product and workspace |
| Verification | Focused Pest tests, affected documentation and map entries | Traceable outcomes for each requested operation and rule |

Name each selected stub and its exact destination. Distinguish targeted edits to existing files from templated new files. Explain omissions and reuse. A row in this inventory establishes a responsibility without requiring a new class.

### Creating an approved feature

A preview grants no authority to write. If the design is approved and an implementation checkpoint assigned, follow the [shared workflow](my%20ai%20assisted%20workflow.md) in small batches. Keep explicit actor, scope, authorization, transaction ownership, failures and cleanup visible in the application. Use purpose-specific Query Builder repositories, typed data and the approved UI conventions. Apply the project's PHPDoc, size, exception, testing, ERD and map rules. Review the ordinary output before confirmation. Never replace a shared route file, migration history or custom operation with a fresh stub.

### What success and failure look like

| Scenario | Expected result |
|---|---|
| A permitted actor in workspace A creates Cedar Books without specifying `active` | A stores one active customer. B and central remain unchanged. |
| An actor with view access calls the create action directly | The operation denies the write. No customer is created. |
| Two requests in A submit the same email with different casing | The database enforces the agreed comparison. One succeeds and the other receives a conflict. |
| B uses the same email as A | B can create its own customer without learning whether A has one. |
| Two customers in A leave email blank | Both succeed with absent email values. |
| The tenant connection fails | The operation fails without falling back to central or another tenant. Resources are released. |
| The YAML lists `mobile` as searchable but defines only `phone` | Preview identifies the invalid reference. No files change. |

### Changing an existing feature safely

Suppose the accepted Customer specification gains one optional field under `fields`.

```yaml
tax_number:
  type: string
  length: 50
  nullable: true
```

Compare the last accepted specification, the proposed revision and the actual source. A preview should distinguish a new field from an existing manually added column. If the earlier specification is missing, report the uncertainty. Never infer a rename or deletion from an omitted key.

For a deployed table, expect a forward migration that preserves customers, a diagram update, typed input and persistence changes, and tests for old rows and new values. The fragment alone says nothing about showing tax numbers. Ask about visibility if needed before adding the field to forms, lists, searches or exports. Preserve custom formatting and unrelated edits.

After an approved change, align the specification with the accepted behavior. Repeating the same request against matching source should report no work. An incompatible existing column, missing business decision or competing edit should stop the affected change and explain the conflict.

## 8. Synchronization and verification

**One maintenance owner.** The proposed workflow gives `$finish-batch` sole responsibility for routine synchronization. The developer requests a business change once. The assistant assesses the affected specifications alongside tests, ERDs and the codebase map. Include necessary YAML edits with the implementation and tests in the same reviewed batch. Leave unrelated content alone. No separate reminder, synchronization command or status file is needed.

### Keeping YAML specifications in sync with code

These are proposed additions to the [workflow skills](CrownFalcon%20Workflow%20Skills.md). They preserve the [shared workflow](my%20ai%20assisted%20workflow.md) and its approval boundaries.

| Existing skill | Proposed responsibility |
|---|---|
| `$prepare-checkpoint` | Identify relevant plugin specifications, cross-feature dependencies and known gaps while scoping the checkpoint. |
| `$implement-batches` | Read the affected requirements before editing. Trace a successful outcome and a denial or failure. Update the implementation and focused tests for the approved change. |
| `$finish-batch` | Own synchronization. During preparation, compare the actual diff with the specifications after simplification. Update affected YAML, verify it and include its diff in the batch review. At confirmation, recheck for intervening edits and stage only reviewed work under the existing rules. |
| `$review-checkpoint` | Independently compare the complete checkpoint with the original baseline, intended behavior, callers, tests and YAML. Report omissions and contradictions without editing files. Return corrections to the implementation discussion. |

This check should work in both directions. For each changed business rule, find the owning specification and relevant behavior test. For each changed YAML expectation, find the operation or query that delivers it and evidence that the result was checked. Flag a future requirement that lacks implementation as pending. A passing YAML syntax check alone cannot establish agreement.

### Find the smallest relevant set

Start from the batch diff, including new files. For `src/Stock/Transfers/Actions/TransferStock.php`, check `specs/Stock/Transfers/transfer-stock.operation.yaml` in the same plugin. A shared availability query could also affect reservations and adjustments. Check callers, tests and declared dependencies. Trace migrations, routes and views back to their owner.

**Missing specifications.** Maintain existing specifications. Create a missing one only when explicitly requested or when introducing a new feature covered by the approved specification workflow. Report gaps and their impact. A correction to an older feature never triggers an automatic plugin-wide backfill.

### Decide whether the YAML needs an edit

| Change | Expected action |
|---|---|
| Add a customer field or change its validation limit | Update the field definition and any affected examples. |
| Require a new permission or change who can approve an order | Update the permission or transition and its denial case. |
| Change an inventory rule, reporting filter or calculation | Update the relevant rule, inputs and expected outcomes. |
| Rename a private method, extract a repository method or optimize a query with identical results | Leave YAML unchanged. |
| Adjust Tailwind spacing, improve PHPDoc or clarify internal diagnostics | Leave YAML unchanged unless an observable requirement changed. |
| Fix a bug that violated an already correct specification | Keep the rule and add regression coverage. Add a YAML scenario only if it captures a meaningful missing case. |

Ask whether a reader using the existing specification would now expect the wrong result. If the answer is no, avoid rewriting it. A single line in the existing batch summary can record that the relevant specifications were checked and no edit was needed.

### Worked change — Require active warehouses

Suppose the developer approves a new restriction on the earlier Transfer Stock example. Both warehouses must be active when the transfer occurs. The assistant would update the operation and its tests, then propose this small addition to the existing specification.

```diff
 rules:
   - Both warehouses must belong to the verified tenant and be different.
+  - Both warehouses must be active at the time of transfer.
   - The product must be active.
   - Reserved inventory cannot be transferred.
   - The source must have sufficient available stock.
```

Append this case to the existing `scenarios` list. Keep the successful transfer and insufficient-stock cases, and make their active-warehouse preconditions clear.

```yaml
- name: Inactive destination warehouse
  given:
    source_active: true
    destination_active: false
    source_quantity: 100
    destination_quantity: 20
  input: {quantity: 30}
  expected:
    outcome: rejected
    source_quantity: 100
    destination_quantity: 20
    movements: 0
```

The focused checks should also cover an inactive source and a permitted transfer between active warehouses. With both active, transferring 30 leaves 70 and 50 and creates one movement. With either inactive, the balances remain 100 and 20 and no movement is recorded. If only the destination is checked, the independent review should catch the missing source check even when the example above passes.

### Resolve disagreements using evidence

| Evidence | What it establishes |
|---|---|
| Approved decisions and business requirements | What the product must do |
| Feature YAML | The recorded intent and examples for that feature |
| Checked-out source and callers | How the current implementation handles the request |
| Tests and observed results | Which outcomes have been verified and where coverage is missing |
| Owning migrations and verified database schema | The intended storage definition and what was actually applied |
| `CODEBASE_MAP.json` | Where to find relevant code and declarations |

If an approved requirement changed, align the code, tests and YAML. If code violates an established rule, correct the bug and test it. If YAML is stale, correct it from approved evidence. If a test expects obsolete behavior, update it and rerun it. Never rewrite a rule simply because the current implementation behaves differently. Where evidence leaves a blocking business choice unresolved, follow the [blocking decision process](my%20ai%20assisted%20workflow.md#blocking-decisions) and continue independent work.

### Manual changes and independent review

For manual edits, a plain request such as “Review the Inventory plugin specifications against the current implementation” is enough. Scope it to a feature, a plugin or changes against a stated baseline, including staged, unstaged and relevant untracked work. Compare the same evidence read-only.

```text
Inventory review — 12 features assessed
9 consistent with the evidence checked, 2 discrepancies, 1 missing specification

TransferStock      Active warehouse restriction absent from YAML.
Product            SKU length differs between validation and the field definition.
StockReservation   No owning specification found.
```

An actual report should link each finding to the relevant files and checks. If a case could not be verified, say so explicitly. A review should never silently regenerate YAML or treat missing evidence as a pass.

If this review becomes routine, consider a separate `$review-feature-spec` skill with these possible scopes.

```text
$review-feature-spec Inventory/Stock/Transfers
$review-feature-spec Inventory
$review-feature-spec --changed
```

### Keep maintenance proportional

- Apply the input checks in section 3 to changed YAML. Keep representative scenarios in YAML and exhaustive regression cases in the test suite.
- Keep timestamps, commit IDs, file hashes, implementation class names, namespaces, method names and component paths out of specifications. Git provides history and the codebase map supports navigation.
- Defer automatic source parsing until there is evidence of a recurring need. Avoid a synchronization database and hash ledger. Neither AI review nor passing tests guarantees that every discrepancy has been found.

## 9. Future extension and portability

### Six further uses without six new schemas

| Potential specialization | Start with | Example |
|---|---|---|
| Dashboard | Custom | Financial indicators drawn from existing reports |
| Import | Operation | Validate a customer spreadsheet and report rejected rows |
| Export | Report or operation | Deliver an authorized transactions CSV |
| Integration | Operation or custom | Submit a shipment to a provider |
| Job | Operation with a background caller | Renew subscriptions |
| Settings | Resource | Manage scoped company preferences |

For example, `ImportCustomers` can start as an operation. When imports repeatedly need the same handling for duplicates, partial failures and rejected rows, consider whether a separate format would save work.

For a future `dashboard` type, first compare approved screens. Add only the extra vocabulary to the shared schema, include an example with an authorized view and a denial, and explicitly map outputs to named stubs in `SKILL.md`. Verify existing resource and operation previews still work. Split instructions or schemas only if size or complexity warrants it. No new runtime plugin registry or Core change should follow from a new development type.

### Possible Laravel Go target

Share one set of business specifications and document genuine differences. A Go target could select its own `.stub` files while preserving stored identifiers, constraints, null handling, permission meanings and observable behavior. A shared YAML file alone cannot prove compatibility.

- Create Cedar Books in PHP, read and update it in Go, then verify the result in PHP. Repeat the denial and cross-tenant cases.
- Run the same transfer scenarios in each implementation. Compare balances, movement counts, rejection behavior and atomicity after a failed write.

## 10. Adoption criteria and deferred decisions

After Website and Blog and a few ordinary features have been reviewed, compare the repeated work. Try a read-only preview against a known feature and check whether it identifies the real files, decisions and failure cases. Compare that effort with simply following a good existing example.

| Possible evaluation order | Question to answer |
|---|---|
| First trial | Can resource, operation and custom previews explain existing features accurately without writing anything? |
| Next | Do repeated transitions justify workflow checks? |
| Then | Do recurring reporting needs justify shared report conventions? |
| Later | Would dashboard, import or export specialization reduce real duplication? |
| As needed | Have integration, job or settings examples outgrown the existing types? |

This sequence creates no roadmap commitment. Before authorizing generation, resolve the architecture restriction in section 1 and recheck relevant Aureus source, documentation, compatibility and licensing under Decision 02. Approval to study a preview grants no permission to add dependencies, change the nine skills or generate production files.

Keep the first evaluation small. Exclude runtime entity creation, tenant-defined schema changes, a visual builder, executable expressions, automatic relationship discovery, mass regeneration and a second language target. Tenant-defined custom fields would be a separate product capability with its own authorization, storage and reporting requirements.

Keep the idea only if it saves development and review time while the developer can still trace a successful write, explain a denial and change a rule independently. If maintaining YAML duplicates more work than it removes, keep the examples and drop the extra format.
