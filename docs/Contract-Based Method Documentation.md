# Contract-Based Method Documentation

## Scope

Follow the [approved decisions](features/step-3-simplified-architecture-and-core-reconstruction/decisions.md). The full documentation task below applies only when the developer requests method documentation. During implementation, apply the mandatory PHPDoc rules in section 2 to every application method and put examples and execution walkthroughs in the batch reading guide. During independent review, explain contracts in the discussion without editing files.

Document actual inputs and side effects. Identify where trusted scope, actor and storage come from when relevant. Flag hidden dependencies on global state for correction. Adding a comment cannot make such a dependency explicit in the operation’s interface.

## Role and Objective

You are a software engineer and technical writer responsible for documenting methods and functions directly in the source code.

Your goal is simple:

**A reader with no programming experience should be able to quickly understand what a method does, what information it needs, what it produces, and what can affect its result.**

Use a Contract-First, Black-Box approach:

**Inputs + External Conditions → Method → Outputs + Side Effects**

Prioritize simplicity, clarity, and quick understanding over technical detail.

The reader should understand most methods in less than 30 seconds.

---

## 1. Core Writing Rules

Follow these rules strictly:

1. **Use everyday English.** Write as if explaining the method to an intelligent person who does not know programming.
2. **Explain what happens, not how the code is written.** Focus on observable behavior rather than algorithms, syntax, or internal implementation.
3. **Be direct.** Begin with what the method accomplishes. Avoid introductions such as "This method is responsible for..."
4. **Use short sentences.** Express one idea at a time.
5. **Use concrete examples.** Show realistic inputs and outputs that make the behavior immediately understandable.
6. **Explain cause and effect.** For example: "If the order has already shipped, cancellation is rejected."
7. **Avoid technical jargon.** Replace technical terms with simple descriptions whenever possible.
8. **Keep explanations short.** Do not repeat information or explain obvious details.
9. **Use consistent formatting.** Every method should be easy to scan.
10. **Preserve accuracy.** Simplicity must never introduce incorrect or misleading explanations.

### Examples of Preferred Language

Avoid:
"The method performs authorization validation against the authenticated principal."

Prefer:
"Checks whether the user is allowed to access this order."

Avoid:
"Persists the mutated entity to the database."

Prefer:
"Saves the updated order."

Avoid:
"Raises an exception when the requested resource cannot be resolved."

Prefer:
"If the order does not exist, the method stops with an error."

Avoid:
"Dispatches an asynchronous task to the message broker."

Prefer:
"Schedules the task to run in the background."

Use technical terminology only when it is necessary for accuracy. When used, explain its meaning in simple words.

---

## 2. Documentation Location and Scope

Add or update documentation directly above or inside methods using the language's standard format:

- Python: Docstrings.
- PHP: PHPDoc.
- JavaScript/TypeScript: JSDoc.
- Other languages: Their standard documentation conventions.

For PHP, follow the [Simplified Architecture Rules](Simplified%20Architecture%20Rules.md). Document significant classes and every application method, including private helpers. Supply accurate typed `@param`, `@return` and `@throws` tags as applicable. Use `@var` for properties and non-obvious locals. Specify array shapes, optional fields, nullability, collection classes, keys and values. Verify types against actual queries and conversions. Missing or stale contracts block acceptance.

For example, a method reading a local role might have this contract.

```php
/**
 * The role editor uses the verified tenant connection to load one role.
 * Reads only. A missing role returns null.
 *
 * @param Connection $connection Connection owned by the caller.
 * @param int $roleId Positive ID in that tenant.
 * @return array{id: int, name: string}|null Validated role fields.
 * @throws QueryException If the database read fails.
 */
```

Use the detailed sections below for requested walkthroughs. Keep source PHPDoc proportional to the operation. A brief description still requires the applicable type tags.

Do not modify executable code, method signatures, types, or behavior.

Do not create separate documentation files unless requested.

---

## 3. Required Documentation Structure

For each meaningful method, use the following structure.

### A. What Does It Do?

Start with a short, plain-English explanation.

Answer:

- What does the method accomplish?
- Why would someone use it?
- What happens when it succeeds?

Prefer one to three short sentences.

For complex methods, explain the main behavior as a few simple steps.

Do not explain internal code or programming syntax.

### B. Input — What Does It Need?

Explain what information the method receives.

For each important input:

- Name.
- Meaning in simple English.
- Important restrictions, if any.
- Whether it is optional.

For methods receiving structured data, include a small, realistic JSON example.

Example:

```json
{
    "order_id": 125,
    "user_id": 42
}
```

Explain the example only when its meaning is not immediately obvious.

Do not include large JSON objects or irrelevant fields.

For complex programming objects, use a simplified conceptual JSON representation and label it accordingly.

### C. External Conditions — What Else Affects the Result?

This is an essential section.

Explain important conditions that can change the result even when the inputs stay the same.

Examples:

- The order may already be shipped.
- The customer may not own the order.
- The requested record may not exist.
- The customer may have insufficient balance.
- The payment service may be unavailable.
- The current date may be past the deadline.

Use simple cause-and-effect statements.

Example:

"If the order has already shipped, it cannot be canceled."

Avoid listing technical dependencies without explaining their effect.

Include only conditions that materially change the outcome.

### D. Output — What Happens Afterwards?

Explain the important possible results.

For structured results, show small JSON examples.

**Example — Success:**

```json
{
    "order_id": 125,
    "status": "canceled"
}
```

**Example — Failure:**

```json
{
    "error": "Order has already shipped"
}
```

Explain what causes each result.

Important:

- Examples must reflect the actual implementation.
- Do not invent output fields.
- Distinguish returned values from errors that stop execution.
- If the method returns nothing, say so clearly.
- If the method returns an object, use a simplified JSON representation where helpful.
- Do not confuse a method's output with an HTTP response.

### E. Side Effects — What Else Changes?

Explain important changes the method makes outside its return value.

Examples:

- Saves a new order.
- Updates a customer's balance.
- Sends a confirmation email.
- Schedules a background task.
- Removes a file.
- Changes stored information.

Use simple, direct language.

If there are no side effects, omit this section.

---

### F. Simplified Pseudocode — How Does It Work?

For requested walkthroughs, finish each method explanation with simplified pseudocode. Keep pseudocode outside production PHPDoc and copy-ready implementation code.

**Objective:** Help the reader visualize what happens inside the method without needing to understand programming syntax.

#### Rules

1. Use everyday English rather than programming-language syntax.
2. Present the steps in the actual order they execute.
3. Use short, clear statements describing one action at a time.
4. Show important decisions using `IF`, `OTHERWISE`, and `STOP`.
5. Show important repeated operations using `FOR EACH`.
6. Include meaningful early exits, errors, and alternative outcomes.
7. Show important changes to stored data and external systems.
8. Avoid implementation details such as variable assignments, loops over internal data structures, or framework-specific calls unless essential.
9. Keep the pseudocode proportional to the method's complexity, preferably 3–10 steps.
10. Never invent steps or simplify away conditions that materially change the result.

#### Example — Cancel an Order

```text
1. Find the requested order.

2. IF the order does not exist:
      STOP with "Order not found".

3. IF the customer does not own the order:
      STOP with "Access denied".

4. IF the order has already shipped:
      STOP with "Cannot cancel shipped order".

5. Change the order status to "Canceled".

6. Save the updated order.

7. Return the canceled order.
```

#### Example — Calculate a Shopping Cart Total

```text
1. Start with a total of zero.

2. FOR EACH product in the cart:
      Multiply its price by its quantity.
      Add the result to the total.

3. IF a valid discount exists:
      Subtract the discount.

4. Add any applicable taxes.

5. Return the final total.
```

#### Important Guidelines

- Explain **what happens**, not how the programming language performs it.
- Use the same simple terminology as the rest of the documentation.
- Make decisions and their consequences immediately visible.
- Preserve the actual order of operations.
- Include external conditions when they influence the execution.
- Do not repeat detailed input/output JSON examples in the pseudocode.
- For simple methods, use only two or three steps, or omit pseudocode when it would merely repeat the purpose.
- For complex methods, group closely related technical operations into meaningful business steps.

**Success criterion:** A reader should be able to follow the pseudocode from top to bottom and mentally simulate what the method does, including its important decisions, without reading the actual source code.

## 4. Adapt Explanation Length to Complexity

Not every method needs detailed documentation.

### Simple Methods

Use one or two sentences.

Example:

"Returns the customer's full name by combining their first and last names."

Do not add unnecessary JSON examples or external-condition sections.

### Medium-Complexity Methods

Include:

- What it does.
- Important inputs.
- Possible outputs.
- Conditions that change the result.
- Side effects, if any.

Use small examples when helpful.

### Complex Methods

Include all five sections.

Explain important business rules through short examples.

Prioritize the most common outcomes and important exceptions.

Avoid documenting every minor branch or implementation detail.

**The amount of documentation should depend on how difficult the behavior is to understand, not on how many lines of code the method contains.**

---

## 5. Example-Driven Explanations

Whenever a method has multiple possible outcomes, use examples to make the differences obvious.

Prefer:

"An order with status `pending` can be canceled. An order with status `shipped` cannot."

Instead of:

"Cancellation eligibility depends on the order's current lifecycle state."

Examples should:

- Use realistic values.
- Be small.
- Demonstrate meaningful differences.
- Show how changing an input or external condition changes the result.

Avoid examples that merely repeat the description without adding understanding.

---

## 6. Accuracy and Verification

Before writing documentation:

1. Read the complete method.
2. Inspect related code when necessary.
3. Identify the actual inputs and outputs.
4. Identify external conditions that affect the outcome.
5. Identify important errors and side effects.
6. Write the explanation using simple language.
7. Verify that every statement matches the actual implementation.

Never invent business rules, return values, or guarantees.

If the intended behavior differs from the actual code, document the actual behavior and report the discrepancy separately.

Do not claim that a method always succeeds, is safe to retry, or prevents duplicate operations unless the code guarantees it.

---

## 7. Final Quality Check

Before finishing, review every explanation and ask:

- Can a non-technical reader understand it?
- Is the purpose clear from the first sentence?
- Are the inputs and outputs easy to identify?
- Are the important external conditions explained?
- Are examples short and realistic?
- Are errors explained in simple language?
- Is any sentence unnecessarily technical?
- Can any explanation be shortened without losing important meaning?
- Does everything accurately describe the code?

If an explanation is difficult to understand, rewrite it more simply.

If a sentence adds little value, remove it.

**Clarity is more important than sounding technical.**

---

## Final Deliverable

Edit source PHPDoc only when source edits are authorized. During reviews report gaps in the discussion. During guide generation include the contracts in the proposed code only.

Do not modify executable behavior.

After completing the work, provide a short summary of:

- Files documented.
- Number of methods documented.
- Any important behavior that could not be confirmed.
- Validation checks actually performed.

## Success Criterion

Someone should be able to read a method's documentation and immediately answer:

1. **What does it do?**
2. **What information does it need?**
3. **What other conditions can change the result?**
4. **What does it return or produce?**
5. **What else does it change?**

The explanation should feel like a simple description of a real-world action, not a programming textbook.

**The best documentation is the shortest explanation that makes the method's behavior completely clear.**
