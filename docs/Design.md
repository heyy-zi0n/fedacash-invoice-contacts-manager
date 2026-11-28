# UI/UX Design Specification
## Mini Invoice & Contacts Manager

**Frontend constraint:** HTML, CSS and vanilla JavaScript.  
**Styling:** Tailwind CSS.  
**Rendering:** Static HTML screens; data loaded from Laravel JSON API using `fetch()`. No Blade-rendered UI.

## 1. Design direction

Create a restrained, professional small-business finance interface. Prioritize legibility, predictable data tables, clear form hierarchy and a print-friendly invoice. Avoid decorative complexity that slows implementation or obscures financial information.

The FedaCash scenario does not prescribe brand colors, fonts or a reference design. The following is a practical design proposal, not a requirement attributed to FedaCash.

## 2. Information architecture

- Dashboard — optional summary cards and recent invoices.
- Contacts — contact table, create/edit form or modal.
- Invoices — invoice table, create/edit form or modal.
- Invoice Preview — print-focused invoice document.
- Company Settings — company logo upload/replace/remove.
- Cache Management — local-only cache clear control or command guidance.

## 3. Screen specifications

### 3.1 Dashboard (stretch goal)
Purpose: give a quick overview.
- Summary cards: total contacts, total invoices, total paid.
- Optional recent invoices list.
- Loading, empty and API-error states.
- If implemented, summary endpoint is cached for 60 seconds.

### 3.2 Contacts
Purpose: maintain contact records.
- Page title and primary “Add contact” action.
- Table columns: image, name, email, phone, company, actions.
- Create/edit form fields: name, email, phone, company, optional profile image.
- Delete action requires confirmation.
- Empty state explains that contacts can be added to associate them with invoices.
- On narrow screens, use a horizontally scrollable table or responsive contact cards without hiding required information.

### 3.3 Invoices
Purpose: maintain invoices.
- Page title and primary “Create invoice” action.
- Table columns: invoice identifier, contact, amount, due date, status, actions.
- Actions: Preview, Edit, Delete.
- Create/edit fields: contact dropdown, amount, due date, description, status.
- Status control offers only Draft, Sent and Paid.
- If there are no contacts, disable or defer invoice creation and provide a link to create a contact.
- Use clear status text; do not rely on color alone.

### 3.4 Invoice Preview
Purpose: show a printable invoice.
- Clean document layout with company logo at top.
- Contact name, email and company.
- Invoice details: amount, due date, description and status.
- Print button hidden in print stylesheet.
- Use a white print surface, readable type and sensible page margins.
- Optional PDF download is secondary.

### 3.5 Company Settings
Purpose: manage the company logo.
- Show current logo preview or an empty placeholder.
- File input with allowed types and 2 MB maximum explained.
- Upload/replace and remove actions.
- Show upload progress and validation feedback.

## 4. Reusable components

- Application header/sidebar navigation.
- Page heading with primary action.
- Data table and responsive table wrapper.
- Form field with label, hint and inline error.
- Primary, secondary and destructive buttons.
- Confirmation dialog.
- Status badge with text label.
- Empty state.
- Loading state.
- Toast/inline feedback message.
- Image preview/upload field.

Use consistent components and interaction patterns across Contacts and Invoices.

## 5. Visual tokens

The scenario does not define a brand palette. Use neutral surfaces with one restrained accent. Proposed starting tokens:

| Token | Proposed value | Usage |
|---|---|---|
| Page background | `#F6F7F9` | Main application background |
| Surface | `#FFFFFF` | Cards, forms and tables |
| Primary text | `#17202A` | Headings and body |
| Secondary text | `#667085` | Supporting information |
| Border | `#E4E7EC` | Dividers and field borders |
| Accent | `#3157D5` | Primary actions and focus |
| Success | `#16845B` | Success feedback |
| Warning | `#A15C07` | Warning feedback |
| Danger | `#B42318` | Delete and error feedback |

Use a legible sans-serif system font stack. Establish a consistent spacing scale (4/8/12/16/24/32 px) and modest corner radii. These are proposed design decisions and may be refined before implementation, but must remain consistent once approved.

## 6. Responsive behavior

- Desktop: persistent navigation and full data tables.
- Tablet: compact navigation and fluid content width.
- Mobile: collapsible navigation, stacked page actions, full-width forms and horizontally scrollable tables or card presentation.
- Invoice preview must remain readable on mobile and print cleanly on paper.
- Touch targets should be comfortably usable.

## 7. Interaction and accessibility

- Every input has a visible label.
- Required fields are identified in text, not color alone.
- Keyboard navigation and visible focus states are supported.
- Dialogs have accessible names and predictable focus behavior.
- Errors are associated with their fields and announced where practical.
- Buttons have clear action labels; destructive actions require confirmation.
- Maintain sufficient text/background contrast.
- Loading, empty, success and error states are designed for every data-driven screen.
- Avoid using color as the only indicator of invoice status.

## 8. Print behavior

The invoice print stylesheet must:
- Hide application navigation and action buttons.
- Print only the invoice document.
- Preserve the logo and essential invoice information.
- Use high-contrast text on a white background.
- Avoid clipping content and unnecessary page breaks.

## 9. Design acceptance checks

- Contacts and invoices use consistent table, form and feedback patterns.
- All required invoice details are visible in preview.
- Mobile layouts do not make core actions inaccessible.
- Form validation feedback is understandable.
- Print output is clean and does not include application chrome.
