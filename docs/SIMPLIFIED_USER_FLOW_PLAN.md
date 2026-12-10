# SALO — Simplified User Flow Plan

> **Purpose:** Streamline the processes for all four SALO user roles (**Customer**, **Restaurant Owner**, **Rider**, and **Admin**) so the system is clean, realistic for a school project, and smoothly connected end-to-end—without enterprise-level friction.
>
> **Status:** 100% Approved — Ready for Implementation (No code changes made yet)

---

## 1. Approved: Email OTP Verification Flow

**Status:** Approved

### Goal
Verify that every user's email is real **once** during account creation, instead of letting unverified accounts register and then forcing repeated OTP steps on every application.

### How It Works

1. **Account Creation (Sign Up) — Required OTP**
   - When a new user registers, SALO sends a 6-digit OTP to their email (`email_verification` purpose in `OtpService`).
   - Once the user enters the valid OTP, their account is created/activated with `email_verified_at` set.
   - All roles (Customer, Restaurant Owner, Rider) start from a verified email account.

2. **Restaurant Partner Application — Inline OTP Only If Using a Different Email**
   - Remove the standalone "Step 1: Email Verification" page from the application wizard.
   - Inside **Business Information**, the **Business Email** field is pre-filled with the user's already-verified SALO account email and displays a **"Verified"** badge.
   - **If the applicant keeps their account email:** No OTP is required; they can proceed immediately.
   - **If the applicant changes it to a different business email** (e.g., `orders@myrestaurant.com`): A **"Send OTP"** button appears inline next to the email field (`restaurant_application` purpose in `OtpService`). They must verify that business email before submitting.

3. **Rider Application — No Extra OTP Step**
   - Remove the standalone "Step 1: Email Verification" page from the rider application wizard.
   - Automatically uses the rider's already-verified SALO account email (same inline OTP rule only if a separate email is ever allowed).

---

## 2. Approved: Simplified Application Document Requirements

**Status:** Approved

### Goal
Keep enough real documents so Admin verification stays realistic and meaningful, while removing repetitive/enterprise paperwork that slows down onboarding and demos.

### Restaurant Partner Application (10+ slots → 2 Required)
- **Keep (Required):**
  1. **Business / Mayor's Permit (or DTI/SEC Registration)** — Strongest single proof of business legitimacy and address (in the Philippines, DTI/SEC, Barangay Clearance, Sanitary, and Fire Safety are already prerequisites for a Mayor's Permit).
  2. **Owner's Valid Government ID** — Verifies that the applicant is a real person matching the account holder.
  *(Logo / Cover photo remains optional branding, not a legal document.)*
- **Remove:**
  - Separate DTI / SEC / CDA Certificate (merged/covered by Business Permit)
  - Proof of Business Address (already printed on the Business Permit)
  - Barangay Clearance, Sanitary Permit, Fire Safety / FSIC (redundant prerequisites of Mayor's Permit)
  - BIR Form 2303 (tax withholding out of scope)
  - Authorization Letter / Board Resolution (corporate chain paperwork)
  - Proof of Bank Account Ownership (no automated bank payouts)
  - Extra Branch Permits (1 restaurant = 1 location)

### Rider Application (up to 14 slots → 2–3 Required)
- **Keep (Required):**
  1. **Valid Government ID** *(1 single file, merged instead of separate Front + Back)* — Proves rider identity for all delivery methods.
  2. **Driver's License** *(Required for Motorcycle only)* — Basic legal requirement to drive a motorcycle.
  3. **OR/CR (Combined 1 file)** *(Motorcycle only)* **or Vehicle Photo** *(Bicycle / E-bike / E-scooter)* — Simple proof of delivery vehicle.
  *(Optional: regular Profile Photo upload instead of a mandatory live camera selfie.)*
- **Remove:**
  - Separate ID Front & ID Back uploads (merged into 1)
  - Mandatory Live Camera Selfie Capture (prone to webcam issues on desktop demos)
  - Separate LTO OR, LTO CR, Motorcycle Plate Photo, TPL/Comprehensive Insurance, and Vehicle Owner Authorization Letter
  - Bicycle / E-bike / E-scooter Purchase Receipts & Specs
  - All 4 Background Clearances (NBI, Police, Barangay, Medical Certificate)
  - Proof of E-Wallet / Bank Account Ownership

---

## 3. Approved: Clean Multi-Branch & Menu Visibility Flow

**Status:** Approved

### Goal
Keep multi-branch support realistic (different locations = separate restaurant cards on the customer side) while removing branch-permit bottlenecks, manual "publish menu" confusion, and repetitive menu entry.

### How It Works
1. **Multi-Branch in Application & Customer View**
   - Keep the simple *"Does your restaurant have other branches? (Yes / No)"* question in the Business Application.
   - If **Yes**, the applicant enters each additional branch's **Branch Name & Location**.
   - Upon Admin approval, each branch is created as its own restaurant card on the customer ordering page (`<Restaurant Name> — <Branch Name>`).
   - **Remove** separate per-branch permit uploads and the separate Admin **Branch Permits** review queue (the main Business Permit covers the application).

2. **Auto-Live Visibility (No Manual "Draft / Publish" Button)**
   - Remove the manual *"Publish Menu"* gate.
   - **0 menu items:** The branch stays hidden from customers so shoppers never see an empty store; the Owner Dashboard shows a clear prompt (*"Add at least 1 menu item to make this restaurant visible to customers"*).
   - **1+ menu items:** The branch **automatically appears** on the Customer ordering page.
   - Owners keep one simple **Open / Closed (Accepting Orders)** switch to pause orders anytime.

3. **Shared Menu Across Branches (Copy / Select from Main Branch)**
   - Owners do **not** have to re-type or re-upload every dish one by one for each branch.
   - On any child branch's Menu page, a **"Copy from Main Branch"** button opens a checklist of existing Main Branch items (with a **"Select All"** option) to include in that branch.
   - When adding a **new menu item** on a multi-branch restaurant, the Add Item form includes an **"Available at Branches"** checklist (with a **"Select All"** option; hidden for single-location restaurants) so the owner can add a dish only to selected branches (e.g., Main Branch + Branch 2, excluding Branch 3).
   - Each branch can still independently mark items **Available / Sold Out / Hidden** or add branch-specific items.

---

## 4. Approved: Simplified Application Steps & 1-Click Admin Approval

**Status:** Approved

### Goal
Cut down overly long onboarding wizards to 3 clean steps each and remove redundant post-approval walls so approved Owners and Riders can use the system immediately.

### 1. Restaurant Partner Application (8 Steps → 3 Steps)
- **Step 1: Business & Location Info**
  - Restaurant Name, Cuisine / Category, Short Description, Contact Phone
  - Business Email *(pre-filled with verified SALO account email; inline **Send OTP** only if changed)*
  - Main Branch Address
  - *"Do you have other branches? (Yes / No)"* → if Yes, add Branch Name & Location
  - Service checkboxes: *Offers Delivery / Offers Pickup / Accepts Reservations*
- **Step 2: Required Documents**
  - **Business / Mayor's Permit (or DTI/SEC)** *(Required)*
  - **Owner's Valid Government ID** *(Required)*
  - Optional: Restaurant Logo / Cover Photo
- **Step 3: Review & Submit**
  - Summary of details + uploaded files + 1 Terms checkbox → **Submit Application**
- *(Removed: Representative step, Payout/Bank step, Operating Hours/Config step.)*

### 2. Rider Application (10 Steps → 3 Steps)
- **Step 1: Personal & Vehicle Info**
  - Uses already-verified SALO account email *(no OTP step)*
  - Full Name & Phone *(pre-filled from account)*, City/Area
  - Delivery Method *(Motorcycle / Bicycle / E-bike / E-scooter / Walking)*
  - Basic Vehicle Info *(Motorcycle only: Brand/Model & Plate Number)*
- **Step 2: Required Documents**
  - **Valid Government ID** *(1 file, Required)*
  - **Driver's License** *(Required for Motorcycle only)*
  - **OR/CR (1 file)** *(Motorcycle)* or **Vehicle Photo** *(Bike / E-bike / E-scooter)*
  - Optional: Profile Photo *(normal upload, no mandatory live camera selfie)*
- **Step 3: Review & Submit**
  - Summary of info + uploaded files + 1 Rider Agreement checkbox → **Submit Application**
- *(Removed: Emergency Contact step, Shift/Coverage schedule step, Payout/Bank step, 4 Clearance uploads.)*

### 3. Admin Review: 1-Click Approval & Instant Access
- Allow Admin to **Approve** or **Reject (with reason)** directly from `submitted` — no mandatory *Start Review* step or per-document verification checkboxes.
- **On Restaurant Approval:** Main restaurant + any added branches become `active` immediately (no separate Branch Permits queue). Owner enters `/owner` and goes live automatically once 1+ menu item exists.
- **On Rider Approval:** Rider becomes `active` immediately (`rider_status = 'active'`), removing the separate *"Activate Rider"* gate and *"Awaiting Activation"* screen. Rider enters `/rider`, toggles **Online**, and can accept deliveries right away.

---

## 5. Approved: Simplified Order & Delivery Flow

**Status:** Approved

### Goal
Remove hidden checkout blockers and unnecessary status clicks so a food order flows cleanly from **Customer → Restaurant Owner → Rider → Completed** with full receipt support.

### 1. Simple, Reliable Checkout (Customer)
- **Remove strict Operating Hours & Service Area blockers:** Customers can order anytime as long as the restaurant is **Active**, has **1+ available menu item**, and its simple **Open / Accepting Orders** toggle is ON. *(Operating hours remain visible as store info, not a hard checkout block.)*
- **Multi-Restaurant & Multi-Address Checkout (Clean Per-Sub-Order Flow):**
  - Keep SALO's multi-restaurant cart and optional per-item multi-address splitting (`CartPage.jsx` — default is 1 address per restaurant, with *"Split items to different addresses"* neatly tucked inside each restaurant card).
  - Remove the strict `checkAddressCoverage` blocker so splitting across addresses never fails with *"address not covered"*.
  - Each **(Restaurant + Delivery Address)** pair becomes an independent **Sub-Order** with its own Delivery Fee (`₱25 base + ₱10/km, max ₱120`), its own ₱15 Small Order Fee check (if under ₱100), its own Restaurant Food Voucher, and its own Rider/status timeline (if one restaurant rejects, the other sub-orders continue unaffected).
  - Bottom Grand Summary combines all delivery fees, applies max 1 **Admin Delivery Voucher** to the combined delivery fee total, and places all selected orders in 1 click. Include the **Shopee-style Available Vouchers picker** (no manual promo-code typing). Fall back cleanly to the ₱25 base delivery fee if map coordinates are missing.
- **Customer Cancel:** Allowed while the order is still **`Pending`**.

### 2. Clean Delivery Flow (Customer → Owner → Rider)
1. **`Pending`** — Customer places a COD Delivery order.
2. **`Preparing`** — Owner clicks **1 button: "Accept & Prepare"** *(combines `Accepted` + `Preparing`, or clicks **Reject** with a reason)*.
3. **`Ready`** — Owner clicks **"Ready for Rider"**. The order immediately appears on the Rider's Deliveries screen.
4. **`Out for Delivery`** — Online Rider clicks **Accept** → **Picked Up** on the same Deliveries screen *(no bouncing between separate Deliveries and Active Delivery pages)*.
5. **`Completed`** — Rider clicks **"Mark Delivered & Paid"** *(COD amount pre-filled — 1 click to confirm cash collected, plus an **optional Proof of Delivery photo** upload)*. Marks both delivery as `delivered` and order as **`completed`**, marks cash payment as **`paid`**, and unlocks the Receipt for Customer, Owner, and Rider.

### 3. Clean Pickup Flow (Customer → Owner)
1. **`Pending`** — Customer places a Pickup order.
2. **`Preparing`** — Owner clicks **"Accept & Prepare"**.
3. **`Ready`** — Owner clicks **"Ready for Pickup"**.
4. **`Completed`** — Owner clicks **"Mark Picked Up & Paid"** *(marks payment `paid` and unlocks the Receipt)*.

### 4. Cleaner Rider Experience & Embedded Delivery Map (Option 2)
- Place the **Online / Offline toggle** right at the top of the Rider Dashboard and Deliveries page *(remove separate "Go Online" page)*.
- Show **Available Deliveries** and **Current Active Delivery** together on one clean **Deliveries** page.
- **Embedded Free OpenStreetMap (`SharedMap.jsx`) + Simple Route Simulation:**
  - Embedded directly inside the Active Delivery card (Rider) and Order Tracking view (Customer) while `Out for Delivery` (no separate empty Map sidebar page).
  - Displays **Pickup Pin** (Restaurant), **Drop-off Pin** (Customer), **road route line**, **distance**, and an **"Open in Google Maps"** link.
  - When the Rider clicks **Picked Up** (`Out for Delivery`), the **Rider pin** smoothly animates along the route from the Restaurant Pin to the Customer Drop-off Pin (demo-friendly, 100% free, no real GPS hardware needed).
  - Never blocks completion — Rider can click **"Mark Delivered & Paid"** anytime.
- **No Rider COD Limit / Remittance Lock (`RiderCodExposureService`):**
  - Disable the ₱3,000 COD cash-on-hand cap so riders are never locked out of accepting new COD orders.
  - Remove the "Pending Admin Remittance" workflow; marking Delivered & Paid simply records COD as **Collected / Paid** and shows clean **Delivery Fees Earned** + **Total COD Collected** totals on Rider Earnings.
- **Simple Open-Pool Dispatch (No Batching, Expiring Offers, or Handover PINs):**
  - Any `Ready` delivery order appears in the Rider's **Available Deliveries** list until accepted — no expiring offer countdown timers (`DispatchOfferService`).
  - **1 active delivery per rider at a time** — disable multi-order batching and multi-stop routing (`BatchBuilderService` / `RouteExecutionService`).
  - Remove pickup/drop-off handover PIN requirements (`VerificationCodeService`); **"Mark Delivered & Paid"** *(pre-filled COD + optional Proof of Delivery photo)* completes the delivery cleanly.

---

## 6. Approved: Simplified Table Reservation Flow

**Status:** Approved

### Goal
Replace the 11-status reservation lifecycle and complex table-combination / duration-tier rules with a clean, realistic reservation flow that supports a non-refundable reservation fee and optional food pre-ordering.

### 1. Simple Table & Fee Setup (Owner)
- Owner adds basic **Tables** (Table Name + Seating Capacity) and toggles **"Accepts Reservations"** ON/OFF.
- Owner can set a flat **Reservation Fee** (e.g., ₱100, or ₱0 if free), clearly shown as **Non-Refundable**.
- **Remove / Hide:** Table Combinations, Duration Tiers, and Turnover Buffers.

### 2. Booking Form & Payment Rules (Customer)
- Customer picks **Date**, **Arrival Time**, **Number of Guests**, and an **Available Table** (auto-filtered with simple overlap prevention).
- **Fixed 2-Hour Dining Slot (+ 15-Min Cleaning Gap):** Picking an arrival time (e.g., `6:00 PM`) automatically reserves the table for **2 hours** (`6:00 PM – 8:00 PM`) plus a fixed **15-minute cleaning gap** in the background before the next online booking can start, preventing double-booking and giving staff breathing room.
- **Back-to-Back Booking Support (Owner):**
  - Show a simple **"Next booking at [Time]"** reminder badge on the table so staff can politely remind the current guest before their 2-hour slot ends.
  - Keep **1-click "Change Table"** as an optional backup if a guest agrees to switch tables.
- **Optional Pre-Order Food (Customer's Choice):**
  - Customer can choose **Reserve Table Only** *(order later at the restaurant)* OR **Reserve Table + Pre-Order Food**.
  - **Upfront Payment (Demo Online Payment):** Customer pays the **Reservation Fee** (plus **Pre-Ordered Food** total, if they chose to pre-order) upfront in one step — no `awaiting_payment` limbo.

### 3. Clean Status Lifecycle (Customer ↔ Owner)
- **`Pending`** — Customer submitted & paid upfront; waiting for restaurant confirmation.
- **`Confirmed`** — Owner clicks **Confirm** *(or **Reject** with a reason — if rejected by the restaurant, both the Reservation Fee and any Pre-Ordered Food are marked **Refunded**)*.
- **`Completed`** — Owner clicks **Mark Completed** once the customer finishes dining *(immediately frees the table if they leave early; stays open if they stay a bit past 2 hours until the Owner clicks it)*.
- **`Cancelled`** — Customer cancels (allowed anytime while `Pending`, or **more than 2 hours before** arrival time if `Confirmed`).
- **`No-Show`** — Owner clicks **Mark No-Show** if the customer fails to arrive after the **1-hour hold period**.

### 4. Cancellation, Late Arrival & Pre-Order Policy
- **Cancellation Cutoff (2 Hours Before Arrival):**
  - **More than 2 hours before** *(or while `Pending`)*: Customer can cancel → Table is freed, **Reservation Fee is Non-Refundable**, and **Pre-Ordered Food is marked Refunded** *(not cooked yet)*.
  - **Within 2 hours of arrival (or at reservation time):** Cancel button is locked with a message to contact the restaurant directly.
- **Late Arrival (1-Hour Table Hold):**
  - Because the Reservation Fee is already paid, the table is held for **1 hour** past the arrival time (no harsh auto-cancellation).
  - After 1 hour with no arrival, the Owner can click **Mark No-Show** → Table is freed, and **both Reservation Fee and Pre-Ordered Food remain Non-Refundable** (protects the restaurant from wasted prepared food).

---

## 7. Approved: Clean Sidebars per Role

**Status:** Approved

### Goal
Hide unused enterprise pages from each role's sidebar (without deleting database tables) so every visible tab works cleanly and connects to the other roles.

| Role | Keep in Sidebar | Hide from Sidebar |
| :--- | :--- | :--- |
| **Customer** *(4 items)* | • Home / Explore<br>• My Orders<br>• Reservations<br>• Settings *(Profile, Addresses, Password; Partner/Rider apply via profile menu)* | • Invitations<br>• Help / Support |
| **Restaurant Owner** *(7 items)* | • Overview *(stats, Open/Closed toggle, branch switcher)*<br>• Orders<br>• Dining & Tables *(Reservations, Tables, Reservation Fee)*<br>• Menu *(auto-live, Copy from Main Branch, Available at Branches)*<br>• Vouchers *(Restaurant food discounts)*<br>• Reports *(simple sales summary)*<br>• Settings *(Store Profile, Branches, toggles)* | • Inventory<br>• Manage Restaurant / Team & Staff |
| **Rider** *(5 items)* | • Dashboard *(inline Online/Offline toggle + today's stats)*<br>• Deliveries *(Available + Active Delivery on one page)*<br>• Delivery History<br>• Earnings<br>• Settings *(Profile & vehicle details)* | • Standalone Map / Tracking page<br>• Schedule<br>• Ratings & Reviews<br>• Support *(and separate Go Online / Safety / Activation pages)* |
| **Admin** *(9 items)* | • Dashboard<br>• Applications *(1-click Approve/Reject)*<br>• Restaurants<br>• Riders<br>• Accounts<br>• Orders *(read-only monitor)*<br>• Reservations *(read-only monitor)*<br>• Discounts *(Platform delivery fee vouchers)*<br>• Settings | • Branch Permits, Administrators, Dispatch Board, Service Areas, Support & Complaints, Finance, Fees & Commissions, Reports & Analytics, Activity Logs, Content Management |

---

## 8. Approved: Shopee-Style Voucher System (Admin + Restaurant + Customer)

**Status:** Approved

### Goal
Provide a clean, adviser-ready discount system without complicated discount-funding math or manual promo-code typing.

### How It Works
1. **Clear Separation:**
   - **Admin Vouchers** → **Delivery Fee Discount ONLY** *(Free Delivery or Fixed ₱ Off Delivery, optional min. order)*.
   - **Restaurant Owner Vouchers** → **Food Subtotal Discount ONLY** *(Fixed ₱ Off Food or % Off Food for that restaurant, optional min. order)*.
2. **Simple 4-Field Creation Form** *(in Admin → Discounts & Owner → Vouchers)*:
   - Voucher Name, Discount Type/Amount, Optional Minimum Order Amount, Active (`ON / OFF`) + optional Expiry Date.
3. **Shopee-Style Voucher Picker (Customer):**
   - Restaurant page shows a small badge if the store has an active voucher *(e.g., `🎟 ₱50 Off Available`)*.
   - Checkout displays an **Available Vouchers** picker where eligible active vouchers appear automatically — customer taps to apply/remove *(max 1 Delivery Voucher + max 1 Restaurant Voucher)*. Ineligible vouchers appear greyed out with *"Spend ₱X more to use"*.
4. **Checkout & Receipt Formula:**
   - `Food Subtotal - Restaurant Voucher + (Delivery Fee - Delivery Voucher) + Small Order Fee (if applicable) = Grand Total (COD)` *(neither discount reduces below ₱0)*.
   - Both applied vouchers are clearly itemized on Checkout, Order Detail, and the Printable Receipt.

---

## 9. Approved: Simplified Fees & Delivery Rules

**Status:** Approved

### Goal
Use realistic, Philippine-economy-friendly delivery and order fees that are transparent to customers and easy for Admin/Owners to manage—without enterprise accounting/commission complexity.

### Rules
1. **Delivery Fee (Admin Controls in Settings):**
   - **Base Fee:** **₱25** *(covers the first 1 km)*
   - **Extra Distance:** **+₱10 per additional km** *(capped at **₱120** max)*
   - **Fallback:** Defaults cleanly to **₱25** if map coordinates are missing *(never blocks checkout)*.
   - **Pickup Orders:** Always **₱0**.
   - **Rider Earnings:** Rider earns the Delivery Fee for each completed delivery *(Admin Delivery Vouchers discount the customer's bill without reducing the rider's fee credit)*.
2. **Small Order Fee (Delivery Only — Option A):**
   - Allow any order amount *(no hard minimum block)*.
   - If a **Delivery** order's food subtotal is **below ₱100**, apply a **₱15 Small Order Fee** with a clear checkout prompt *(e.g., "Add ₱22 more to avoid the ₱15 small order fee")*.
   - **Pickup** orders have **no** small order fee.
3. **Large Orders:**
   - No bulk surcharge; customers are rewarded via **Admin Delivery Vouchers** *(e.g., "Free Delivery for orders ₱350+")*.
4. **Reservation Fee (Restaurant Owner Controls):**
   - Flat non-refundable fee per restaurant *(e.g., ₱100, or ₱0 if free)* set in Owner Dining & Tables / Settings.
5. **Rider Radius / Coverage:**
   - **No hard radius or service-area blocks** during checkout or rider delivery acceptance; display the **distance (km)** on the Rider card for realism.
6. **Dropped Enterprise Fees:**
   - Hide/remove Platform Commission %, Service Fees, Convenience Fees, Rider Tips, and Double-Entry Accounting Ledger.

---

## 10. Approved: Profile Integrity, Local Storage & Simple Account Settings

**Status:** Approved

1. **Owner Profile Integrity (#4):**
   - Keep **Restaurant Name** and **Business Address** **read-only / locked** after Admin approval so verified permit details cannot be silently altered *(display note: "Verified on permit — contact Admin to update")*.
   - Allow Owners to freely edit day-to-day store info directly: **Description, Contact Phone, Logo/Cover Photo, Open/Closed toggle, Service options, and Reservation Fee** *(no Change Request workflow needed)*.
2. **Local File Storage Only (#5):**
   - Keep `PUBLIC_IMAGE_STORAGE=local` and `PRIVATE_FILE_STORAGE=local` on XAMPP disk (no Google Drive OAuth dependency) so menu photos and uploaded documents always load reliably offline or online.
3. **Simple Account Settings (#6):**
   - Keep **1 phone number** directly on Profile, hide multi-contact-number and account-deletion/deactivation bloat from Settings, and use simple password validation *(min. 8 characters)*.
   - **Auto-Filled Saved Addresses:** When adding a Saved Address, auto-fill **Recipient Name** and **Phone Number** from the user's Profile (zero re-typing for own addresses; still editable if sending food to someone else via Multi-Address).

---

## 11. Approved: Clean Settings Pages (All 4 Roles)

**Status:** Approved

### Goal
Trim 34 total settings tabs (including 8 dead Admin placeholders and fake SMS/2FA toggles) down to clean, 100% functional tabs across all 4 roles.

| Role | Keep in Settings | Remove / Hide |
| :--- | :--- | :--- |
| **Customer** *(4 tabs)* | 1. **Profile & Email** *(Name, Email, 1 Phone Number)*<br>2. **Saved Addresses** *(auto-filled Recipient Name & Phone, editable for others)*<br>3. **Password & Security** *(Change Password only)*<br>4. **Appearance** *(Light / Dark mode)* | • Contact Numbers (multi-phone manager)<br>• Notifications (fake SMS), Privacy, 2FA toggle, Danger Zone (Deactivate/Delete) |
| **Restaurant Owner** *(5 tabs)* | 1. **Store Profile & Availability** *(Verified Name & Address read-only; editable Description, Phone, Logo/Cover, Open/Closed, Delivery/Pickup toggles)*<br>2. **Reservations** *(Accepts Reservations toggle + flat Non-Refundable Reservation Fee)*<br>3. **Profile & Email**<br>4. **Password & Security** *(Change Password)*<br>5. **Appearance** *(Light / Dark mode)* | • Orders (stock deduction/prep estimates), Payments/Payouts, Verification & Identity (Change Requests), Notifications, Danger Zone |
| **Rider** *(4 tabs)* | 1. **Vehicle & Profile** *(Read-only verified Vehicle & Plate + Profile Photo + Phone)*<br>2. **Profile & Email**<br>3. **Password & Security** *(Change Password)*<br>4. **Appearance** *(Light / Dark mode)* | • Driver Mode *(Online toggle is on Dashboard/Deliveries)*, Location, Notifications, Privacy & Guidelines, Vehicle Change Requests, Danger Zone |
| **Admin** *(4 tabs)* | 1. **Delivery & Order Fees** *(Live editable Base Delivery Fee `₱25`, Per-Extra-Km `₱10`, Max `₱120`, Small Order Fee `₱15` under `₱100`)*<br>2. **Profile & Email**<br>3. **Password & Security** *(Change Password)*<br>4. **Appearance** *(Light / Dark mode)* | • All dead placeholder tabs *(Branding, Contact, Payments, Maintenance, Legal, Operations, Notifications)* |

---

## 12. Connected End-to-End Loops (Summary)

All four roles connect through **3 core loops**:

```mermaid
flowchart LR
    subgraph Loop1["1. Onboarding Loop"]
        A1["Customer applies (Short Form)"] --> A2["Admin Approves (1 Click)"]
        A2 --> A3["Owner / Rider Ready Immediately"]
    end

    subgraph Loop2["2. Ordering & Delivery Loop"]
        B1["Customer Places Order (COD / Pickup)"] --> B2["Owner Accepts & Marks Ready"]
        B2 --> B3["Rider Picks Up & Delivers"]
        B3 --> B4["Order Completed"]
    end

    subgraph Loop3["3. Reservation Loop"]
        C1["Customer Books Table"] --> C2["Owner Confirms"]
        C2 --> C3["Customer Dines / Completed"]
    end
```

---

## 13. Role-by-Role Summary (All Approved)

| Role | Keep (Core & Connected) | Simplify or Hide |
| :--- | :--- | :--- |
| **Customer** | • Register (with Email OTP) & Login<br>• Browse Restaurants & Menus (1 card per branch)<br>• Multi-Restaurant & Multi-Address Cart/Checkout (COD Delivery / Pickup + Shopee-style Vouchers)<br>• Track Order & View Receipt<br>• Book Table & Track Reservation (Non-Refundable Fee + Optional Pre-Order)<br>• Apply as Restaurant or Rider | • Keep 1 address per restaurant as clean default (multi-address tucked neatly)<br>• Hide Invitations inbox & Help/Support from sidebar |
| **Restaurant Owner** | • Short Application (3 steps instead of 8, with Yes/No branches)<br>• Menu Management (auto-live at 1+ item, copy menu across branches)<br>• Order Handling (`Pending → Preparing → Ready → Completed`)<br>• Reservation Handling (`Pending → Confirmed → Completed`)<br>• Store Profile & simple Open/Closed toggle | • Remove manual "Draft / Publish" menu step<br>• Remove separate Branch Permits workflow<br>• Hide Inventory, Promotions, Table Combinations, and granular Staff Roles |
| **Rider** | • Short Application (3 steps instead of 10)<br>• Online / Offline toggle on Dashboard<br>• View Ready Deliveries & Accept<br>• Mark Picked Up → Mark Delivered (with COD collected)<br>• Delivery History & Earnings Summary | • Remove separate "Admin Activation" gate (`Approved = Active`)<br>• Combine Deliveries & Active Delivery into one clean flow<br>• Hide Schedule, Safety, Support, and Reviews pages from sidebar |
| **Admin** | • Dashboard Overview (counts & summary)<br>• Review Applications (1-click **Approve** or **Reject**)<br>• Manage Restaurants, Riders, & Users (View / Suspend)<br>• Monitor Orders & Reservations (Read-only overview) | • Remove mandatory `Start Review` + per-document verification before approving<br>• Hide Branch Permits, Dispatch Board, Disputes, Finance/Ledger, Fees, Discounts, Service Areas, Content, and Security Sessions from sidebar |

---

## 14. Implementation Phases (100% Approved — Ready When You Say Go)

- **Phase 1 — Onboarding, OTP, Documents, Multi-Branch & Stability Cleanup (Approved)**
  - Add Email OTP verification to Account Registration (**Approved**).
  - Replace standalone Email Verification step in Restaurant & Rider applications with inline verification only when a different business email is used (**Approved**).
  - Reduce Restaurant Application uploads to 2 required documents and Rider Application uploads to 2–3 required documents (**Approved**).
  - Clean Multi-Branch flow: Yes/No branches in application, auto-live at 1+ menu item, Copy from Main Branch menu picker, and "Available at Branches" checklist on Add Item (**Approved**).
  - Shorten Restaurant Application (8 steps → 3 steps) and Rider Application (10 steps → 3 steps) (**Approved**).
  - Make Admin approval 1-click and auto-activate approved restaurants and riders immediately (**Approved**).
  - Keep verified Restaurant Name & Address read-only on Owner Profile, enforce `local` file storage, and simplify Account Settings (**Approved**).
- **Phase 2 — Order, Delivery, Vouchers & Fees Cleanup (Approved)**
  - Rely on the restaurant's Open / Accepting Orders toggle instead of strict operating-hours / service-area / radius blockers during checkout and rider acceptance (**Approved**).
  - Update Delivery Fee to **₱25 base (1 km) + ₱10/extra km (max ₱120)** + **₱15 Small Order Fee** for delivery subtotals under ₱100 (**Approved**).
  - Add Shopee-style Voucher System: Admin Delivery Fee Vouchers + Restaurant Food Vouchers with automatic checkout picker (**Approved**).
  - Simplify order transitions (`Pending → Preparing → Ready → Out for Delivery → Completed` for Delivery; `Pending → Preparing → Ready → Completed` for Pickup) with pre-filled COD confirmation (**Approved**).
  - Combine Rider Available + Active Delivery onto one screen with an inline Online / Offline toggle, embedded free OpenStreetMap (`SharedMap.jsx`) with simple route simulation, optional Proof of Delivery photo, no Rider COD cash-on-hand limit / remittance lock, and simple open-pool 1-delivery-at-a-time dispatch (no batching, expiring offers, or handover PINs) (**Approved**).
- **Phase 3 — Reservation Flow Cleanup (Approved)**
  - Simplify reservation statuses to `Pending → Confirmed → Completed / Cancelled / No-Show` (+ `Rejected`) (**Approved**).
  - Remove Table Combinations, Duration Tiers, and Turnover Buffers; use a fixed 2-hour dining slot + 15-min cleaning gap, Next-Booking reminder, and optional 1-click Change Table (**Approved**).
  - Support flat Non-Refundable Reservation Fee + Optional upfront Pre-Order Food (demo online payment), 2-hour cancellation cutoff, and 1-hour late table hold (**Approved**).
- **Phase 4 — Sidebar, Navigation & Settings Cleanup (Approved)**
  - Trim sidebars across Customer (4), Owner (7), Rider (5), and Admin (9) to show only the active, connected core features (**Approved**).
  - Streamline Settings across Customer (4), Owner (5), Rider (4), and Admin (4 — with live Delivery & Order Fees config, removing all dead placeholders and fake toggles) + auto-fill Saved Address Recipient Name & Phone (**Approved**).
- **Phase 5 — Database Sync & Cleanup for IM Submission (Approved)**
  - Export a fresh, up-to-date `database/salo_db.sql` directly from the working MySQL database so phpMyAdmin imports match 100% with zero missing columns/tables (**Approved**).
  - Remove old/unused `.sql` files in the project root and `database/` (`salo_db_before_seed.sql`, `salo_db_before_wipe.sql`, `salo_riders_backup.sql`, `wipe_salo_db.sql`, `salo_connect_delta.sql`, `normalize_restaurant_image_paths.sql`, etc.) once the fresh `salo_db.sql` is verified (**Approved**).
