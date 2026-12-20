# Krishi Bondhu: Agricultural Management and Marketplace Platform for Bangladesh

**CSE470: Software Engineering: Software Requirements Specification (SRS)**
*End-of-Semester Submission Template*

> **Living document.** This Markdown file is the team's working copy of the SRS and is updated as development
> progresses. Transcribed from `CSE470_SRS_Template_Group-8.pdf` on 2026-11-12. Change it through normal PRs and
> record meaningful scope changes in the revision log at the bottom.

## Prepared by

| Name | GitHub |
| --- | --- |
| Md. Abdullah Al Jarif | jarifff |
| Md. Mahfuz Ahmed Emon | imoooooooon |
| Mehrab Hossain Nizami | mugdhoo44 |
| Mir Mohammad Sajedul Islam | sajedulislam5840 |

Student IDs are kept in the original PDF (local `course-docs/`), not in this public repository.

## Project information

| Item | Value |
| --- | --- |
| Section | Group 8 (Faculty: NZU) |
| Section faculty | Nazmul Islam |
| GitHub repository | <https://github.com/imoooooooon/KrishiBondhu> |
| Tech stack used | PHP 8.4 + Laravel 13 (MVC), Blade, JavaScript, MySQL 8.4 LTS. See [README](../README.md) |

---

## 1. Introduction

### 1.1 Purpose

This document describes the software requirements for Krishi Bondhu. Krishi Bondhu aims to help farmers in
Bangladesh sell crops at fair prices and manage their farming needs. It connects farmers with buyers, workers, and
veterinary doctors. It also provides market prices, cattle records, and farming guidance. Bangla text and voice
support help farmers use the platform.

### 1.2 Scope

Krishi Bondhu is a web-based platform for farmers and other agricultural users in Bangladesh. It helps farmers sell
crops directly to buyers, negotiate prices, and receive payments through the platform.

The platform covers five main service areas:

- **Crop marketplace:** Farmers can list crops for sale. Buyers can search for crops, negotiate prices, and place orders.
- **Cattle breeding records:** Farmers and insemination agents can keep cattle profiles, breeding records, and family history.
- **Market prices:** Users can view local market prices, compare prices, and find nearby markets.
- **Crop and animal health guidance:** Farmers can get basic guidance about crop diseases, animal health, and
  fertilizers. They can also find veterinary doctors.
- **Worker booking and Bangla support:** Farmers can find and book agricultural workers. Bangla text and voice
  features help users access the platform.

The platform serves farmers, buyers, agricultural workers, insemination agents, market price contributors,
veterinary doctors, agricultural product sellers, and administrators.

Krishi Bondhu will not run its own delivery service or perform physical soil tests. It can help users arrange
delivery and use existing soil-test results for fertilizer guidance.

## 2. Overall Description

### 2.1 Product Perspective

Krishi Bondhu is an independent web-based platform for agricultural users in Bangladesh. Its intended users
currently rely on phone calls, middlemen, paper records, and separate services for many farming tasks. Krishi Bondhu
brings crop trading, cattle records, market prices, health guidance, and worker booking into one place. It supports
these activities by helping users share information, keep digital records, and connect with each other.

### 2.2 Product High-Level Summary

Krishi Bondhu will provide the following main functions:

- **Accounts and roles:** Users can access multiple roles through one account. For example, a farmer can also buy
  crops or work on another farm.
- **Crop marketplace and payments:** Farmers can manage crop listings. Buyers can search for crops, negotiate
  prices, place orders, and pay through the platform.
- **Cattle breeding records:** Farmers and insemination agents can maintain cattle profiles and breeding records.
  The system can track family history and warn about possible inbreeding.
- **Market information:** Users can view crop prices, compare local markets, and find market locations. They can
  also view past prices to help plan crop sales.
- **AI-based farming guidance:** The system can suggest possible crop and animal diseases using photos or symptoms.
  It can also suggest fertilizers using available soil information.
- **Veterinary services:** Farmers can find nearby veterinary doctors and contact them for animal healthcare.
- **Agricultural worker booking:** Farmers can post jobs and book workers. Workers can find jobs, apply, and
  negotiate wages.
- **Bangla support:** Bangla text, voice commands, spoken responses, and simple visual controls help users access
  the platform.
- **Administration:** Administrators can manage users and listings. They can also review complaints and monitor
  platform activities.

### 2.3 Users and Characteristics

Krishi Bondhu has eight user roles. One person can use more than one role through the same account.

| User Role | Role and Characteristics |
| --- | --- |
| Farmer | Sells crops, manages cattle records, checks market prices, uses farming guidance, buys agricultural products, and books workers. |
| Buyer | Searches for crops, negotiates prices, places orders, and pays through the platform. Buyers include individual customers, retailers, restaurants, and wholesalers. |
| Agricultural Worker | Searches for farm jobs, applies for work, negotiates wages, and checks bookings. Some workers may have limited experience with websites and prefer Bangla text and voice support. |
| Insemination Agent | Records cattle insemination details, including dates, bull or semen IDs, service costs, and agent information. |
| Market Price Data Contributor | Enters and updates crop prices from local markets. Helps users access accurate market information. |
| Veterinarian | Provides animal health consultations and receives requests for farm visits. Helps farmers with serious animal health problems. |
| Agricultural Product Seller | Lists and sells fertilizers, pesticides, and other farming products through the platform. Provides product details and prices. |
| Administrator | Manages users and listings, reviews complaints, and monitors platform activities. |

### 2.4 Operating Environment

Krishi Bondhu will initially run as a web application. Users can access it through a modern web browser on a
smartphone or computer.

An internet connection is required for all main tasks. Low-data mode will help users access the platform on slow
connections.

Users must allow microphone access to use voice features. For location-based features, users can allow location
access or enter their location manually. Devices must support Bangla text display and audio playback for Bangla
text and spoken responses.

### 2.5 Design and Implementation Constraints

This project will follow the CSE470 rules, including the required MVC architecture.

**(a) Primary Technology Stack**

The application will use PHP with Laravel for the backend. The frontend will use Blade templates, HTML, CSS,
and JavaScript, styled by the Krishi Bondhu design system (custom CSS tokens and Blade components, no CSS framework; see [design-system.md](design-system.md)). MySQL will store the application data.

**(b) MVC Framework and Structure**

Laravel will organize the application into three parts:

- **Model (`app/Models`):** Manages application data and relationships.
- **View (`resources/views`):** Displays pages and forms using Blade templates.
- **Controller (`app/Http/Controllers`):** Handles user requests and connects models with views.

Separate service classes will handle complex tasks, such as price calculations and AI requests.

**(c) AI Features and Service**

The proposed AI service is Gemini API. It will support suggestions about possible crop and animal diseases and
suitable fertilizers. Laravel will call Gemini directly from the server. FastAPI will not be used.

The team plans to use a model with a free tier for initial development and testing. AI features will depend on API
availability and usage limits. The API key will remain on the server. The team will confirm the proposed AI approach
with the faculty.

**(d) Faculty-Approved Exceptions**

No faculty-approved exceptions to the course's technology rules have been granted.

### 2.6 Assumptions and Dependencies (Optional)

**(a) Assumptions**

- Users will have an internet connection and a compatible web browser.
- Users will provide correct information about crops, cattle, products, and jobs.
- Market price contributors will enter and update prices manually. Prices will depend on their updates.
- Users will allow microphone access for voice features. They can allow location access or enter a location manually.

**(b) External Dependencies**

- AI guidance will depend on Gemini API availability and usage limits.
- Maps are planned to use Leaflet with OpenStreetMap. The application will follow the map provider's usage rules.
- F23 uses Chrome's speech service and sends short recordings to the Gemini API in other browsers. Playback uses the browser's speech synthesis and depends
  on the device. Test with Bangladeshi speakers. Azure AI Speech remains an option.
- Online payments will initially use a payment provider's test environment. No real money will be transferred
  during these tests. F26 uses the SSLCommerz sandbox (§3.2), which the faculty approved (reported by Jarif on 20 Dec 2026).
- External services may have free usage limits. Features that use these services may be temporarily unavailable
  when a limit is reached.

## 3. System Architecture

### 3.1 Architectural Overview

Krishi Bondhu will use Laravel and follow the MVC architecture. It will run as one web application connected to a
MySQL database.

The application will have six main areas: accounts, marketplace and payments, cattle records, market information,
health guidance, and worker booking. Bangla text and voice support will work across supported tasks.

**Model:** Models will manage data and relationships. Examples include User, CropListing, Order, Cattle, and Booking.

**View:** Blade templates will display pages and forms. Shared Blade components from the design system make pages fit phone and computer screens.

**Controller:** Controllers will receive user requests, check permissions, and coordinate actions between models
and views.

Separate service classes will handle complex tasks, such as price calculations, breeding checks, and external API
requests.

```mermaid
flowchart TB
    Browser["User Web Browser<br/>Phone or computer"]
    Controllers["Laravel Controllers<br/>Requests and permissions"]
    Views["Blade Views<br/>Pages and forms"]
    Models["Models<br/>Data and relationships"]
    Services["Service Classes<br/>Rules and API connections"]
    DB[("MySQL Database<br/>Stored application data")]
    APIs["External APIs<br/>Gemini API and browser speech services<br/>Payment provider test API"]

    Browser -- "User request" --> Controllers
    Controllers -- "Page data" --> Views
    Views -- "Page response" --> Browser
    Controllers <-- "Data" --> Models
    Controllers <-- "Tasks and results" --> Services
    Services -- "Data" --> Models
    Models <-- "Read and save" --> DB
    Services <-- "API requests and responses" --> APIs
```

*Figure 3.1: MVC Architecture of Krishi Bondhu*

For example, when a farmer submits a crop listing, the controller checks the request and the farmer's permission.
The model saves the listing in the database. The controller then returns a view showing the result.

Each user will have one account and may hold several roles. The backend will check the user's permissions before
allowing access to protected actions.

### 3.2 Technology Stack

| Layer or Purpose | Technology | Use |
| --- | --- | --- |
| Frontend | Blade, HTML, CSS (Krishi Bondhu design system), and JavaScript | Displays pages, forms, and interactive controls on phones and computers. |
| Backend | PHP with Laravel | Handles user requests, permissions, and application logic using MVC. |
| Database | MySQL 8.4 LTS | Stores users, listings, orders, cattle records, bookings, and other application data. |
| Hosting | alwaysdata free plan | Hosts the application and database for the university demonstration. |
| AI Guidance | Gemini API | Provides general farming guidance and suggestions about possible crop and animal diseases. |
| Maps | Leaflet with OpenStreetMap | Displays market and veterinary locations on maps. |
| Bangla Speech | Web Speech API (prototype) | Service commands, product name recognition, guided job posting and spoken results on supported browsers. Provider choice pending speaker tests. |
| Test Payments | SSLCommerz sandbox | Tests payment success, failure, and cancellation without transferring real money. |
| Version Control | Git and GitHub | Tracks code changes and supports collaboration among team members. |

### 3.3 Class Diagram

[Drawio link](https://drive.google.com/file/d/1WFHc6mUnJ_ki_QvPIDDJLbwWoMEMqU7g/view?usp=sharing)

## 4. Requirements and Features

The following requirements describe 26 planned features. Related actions are grouped into one feature. Login,
registration, and password reset support the application but are not counted as separate features.

Small orders use fixed prices. Buyers can add items to a cart and place orders. Bulk orders allow price negotiation
within the seller's limits.

### Crop Marketplace and Price Negotiation

| Req. ID | Requirement | Feature ID and Description | Actor | MVC Components Touched | Sprint Completed | Status |
| --- | --- | --- | --- | --- | --- | --- |
| R1 | Farmers can offer crops for sale. | **F1: Crop Listing Management.** Farmers can create, view, edit, and remove crop listings. Listings include photos, quantity, price, quality, harvest date, and delivery options. Required details are checked before publication. | Farmer | Model: CropListing (+ CropListingPhoto, CropListingDeliveryOption)<br>View: CropListingPages (`resources/views/farmer/listings/`, `resources/views/marketplace/`)<br>Controller: Farmer\CropListingController, MarketplaceController, CropListingPhotoController | Sprint 1 | Completed in staging (Emon, PR #14). Spec: [features/F1-crop-listings.md](features/F1-crop-listings.md). Search/filters are F2, offers F3, cart and orders F5. |
| R2 | Buyers can find crops and request bulk supplies. | **F2: Crop Search and Bulk Requests.** Buyers can filter crops by price, location, and quality. They can post bulk requests, receive offers from farmers, and select an offer. | Buyer, Farmer | Model: CropListing, BulkRequest, Bid (+ BulkRequestAward)<br>View: CropSearchAndRequestPages (`resources/views/marketplace/index.blade.php`, `resources/views/bulk-requests/`)<br>Controller: MarketplaceController (search), BulkRequestController, BulkRequestBidController | Sprint 2 | Completed in staging (Emon, issue #49, PR #50). Spec: [features/F2-crop-search-and-bulk-requests.md](features/F2-crop-search-and-bulk-requests.md). Quality filter uses a farmer-declared sorting grade on F1 listings; selecting an offer records the agreed terms (orders and stock are F5, negotiation is F3). |
| R3 | Buyers and farmers can negotiate bulk crop prices. | **F3: Limited Bulk Price Negotiation.** Farmers set a private minimum price. Buyers can offer prices between that minimum and the listed price. Farmers can accept, reject, or make a counteroffer. The system saves the agreed price. | Buyer, Farmer | Model: CropListing, AgriculturalProduct, PriceOffer (+ PriceOfferEvent)<br>View: NegotiationPage (`resources/views/negotiations/`, offer box on `marketplace.show` and `shop.show`)<br>Controller: NegotiationController | Sprint 3 | Completed in staging (Emon, issue #53, PR #54). Spec: [features/F3-limited-bulk-price-negotiation.md](features/F3-limited-bulk-price-negotiation.md). Works for crop listings (new optional bulk settings) and F25 farm supplies (R25). The buyer fixes the quantity; prices must lie between the private minimum and the listed price; the two sides take turns until one accepts, declines or withdraws. The agreed price is saved as an agreement; orders and stock are F5. |
| R4 | Users can review delivery choices and the full order cost. | **F4: Delivery and Cost Calculation.** Users can choose pickup or delivery arranged by the buyer, farmer, or a third party. The system calculates the crop cost and applicable delivery, packaging, and platform charges before confirmation. | Buyer, Farmer | Model: Order, DeliveryArrangement<br>View: OrderReviewPage (`resources/views/checkout/show.blade.php`, `resources/views/orders/`)<br>Controller: CheckoutController (+ OrderController, ReceivedOrderController) | Sprint 4 | Completed (Jarif, issue #96). Spec: [features/F4-delivery-and-cost-calculation.md](features/F4-delivery-and-cost-calculation.md). At checkout the buyer chooses a delivery type every item accepts and, when someone delivers, their district, then sees goods, delivery, packaging, platform charge and total. The order keeps those amounts. Farmers and sellers must give their district. When someone delivers, the buyer gives an address, and both sides of an order see each other's name and phone (issue #108). Rates are project rates in `config/delivery.php`; payment is F26. |
| R5 | Users can place orders and track stock and order progress. | **F5: Cart, Order, and Stock Management.** Buyers can add fixed-price crops to a cart and confirm orders. Accepted bulk offers can also become orders. The system updates stock, prevents excess orders, and shows order status. Buyers can cancel before processing begins. Cancelled orders release reserved stock. Status updates appear inside the website. | Buyer, Farmer | Model: Cart, CartItem, Order, OrderItem, OrderStatusEvent, CropListing, AgriculturalProduct<br>View: CartAndOrderPages (`resources/views/cart/`, `checkout/`, `orders/`)<br>Controller: OrderController, CartController, CheckoutController, ReceivedOrderController | Sprint 3 | Completed in staging (Emon, issue #55, PR #56). Spec: [features/F5-cart-order-and-stock-management.md](features/F5-cart-order-and-stock-management.md). One cart for crops and farm supplies (R25); each seller's items become one order; confirming takes the stock, cancelling before processing gives it back; F2 selected offers and F3 agreed prices become one order each at their saved price; Placed → Processing → Completed. F5 itself handles the goods subtotal; delivery and the other costs are added by F4, payment is F26. |

### Cattle Breeding and Lineage Management

| Req. ID | Requirement | Feature ID and Description | Actor | MVC Components Touched | Sprint Completed | Status |
| --- | --- | --- | --- | --- | --- | --- |
| R6 | Farmers can maintain records of their cattle. | **F6: Digital Cattle Profiles.** Farmers can register cattle with a unique ID, photo, breed, age, parent details, and health history. They can view and update their own cattle records. | Farmer | Model: Cattle (+ CattleHealthEntry)<br>View: CattleProfilePages (`resources/views/cattle/`)<br>Controller: CattleController, CattleHealthEntryController, CattlePhotoController | Sprint 1 | Completed in staging (Emon, PRs #16 and #17). Spec: [features/F6-digital-cattle-profiles.md](features/F6-digital-cattle-profiles.md). Parent records are plain text until F8; insemination, pregnancy and breeding checks are F7, F10, F9. |
| R7 | Breeding services can be recorded against cattle profiles. | **F7: Insemination Service Records.** Agents can record service dates, bull or semen IDs, costs, and agent details for a farmer's cattle with the farmer's permission. Farmers can view the records. The system keeps a history of changes. | Insemination Agent, Farmer | Model: Cattle, InseminationRecord<br>View: InseminationRecordPages<br>Controller: InseminationController | Not assigned | Planned |
| R8 | Farmers can track cattle family history. | **F8: Parentage and Family Tree Tracking.** Farmers can link calves to their recorded mother and father. The system uses these links to display a family tree across generations. | Farmer | Model: Cattle (self-referencing `mother_id`, `father_id`)<br>View: CattleFamilyTreePage (`resources/views/cattle/family-tree.blade.php`)<br>Controller: LineageController (+ LineageService) | Sprint 2 | Completed in staging (Emon, issue #51, PR #52). Spec: [features/F8-parentage-and-family-tree.md](features/F8-parentage-and-family-tree.md). Parents are linked within the same herd (or kept as external text such as a semen ID); the tree shows three generations and the recorded calves. Inbreeding warnings are F9. |
| R9 | Users can check breeding pairs for possible close relationships. | **F9: Inbreeding Warnings.** Before a breeding service is recorded, the system checks available family records through three generations. It warns about shared ancestors and missing records. | Farmer, Insemination Agent | Model: Cattle (+ the F8 reader; F7's InseminationRecord stores the result)<br>View: BreedingCheckPage (`resources/views/breeding-check/`)<br>Controller: BreedingCheckController | Sprint 4 | Completed in staging (Emon, issue #57, PR #58; used by F7, Sajedul, PR #106). Spec: [features/F9-inbreeding-warnings.md](features/F9-inbreeding-warnings.md). Built: the farmer's check (own cow with own bull or an external reference) through three generations of F8 links, with separate relationship and missing-record findings, and the recording contract. F7's service form and corrections now run it before saving (agents see the limited summary, warnings must be acknowledged, stale reviews and revoked agents are refused) and store the result with each service version. Limitation: F7's sire input is a text reference, so inside the service form the sire's family is reported as not checkable; comparing a recorded bull's family is done on the farmer's breeding check page. |
| R10 | Farmers can track pregnancy and calving dates. | **F10: Pregnancy and Calving Tracking.** Farmers can record pregnancy checks, expected calving dates, and actual calving dates. Checkup and calving reminders appear inside the website. | Farmer | Model: PregnancyRecord, Reminder<br>View: PregnancyTrackingPage<br>Controller: PregnancyController | Not assigned | Planned |

### Crop Prices and Market Locations

| Req. ID | Requirement | Feature ID and Description | Actor | MVC Components Touched | Sprint Completed | Status |
| --- | --- | --- | --- | --- | --- | --- |
| R11 | Users can access manually updated local crop prices. | **F11: Market Price Tracking.** Contributors enter and update crop prices for local markets. Users can view the price per kilogram and the date last updated. Previous price entries are kept for history. | Market Price Data Contributor, Farmer, Buyer | Model: Market, MarketPrice<br>View: MarketPricePages<br>Controller: MarketPriceController | Sprint 1 | Completed (Jarif, PR #28): contributors record prices for 34 farm products (crops, vegetables, fish, meat, poultry, eggs, milk, oil) per kg, litre or dozen, with morning/afternoon/evening prices for vegetables and fish and an estimate for tomorrow; correct (logged) or withdraw (kept) their own entries within 7 days; the public page shows today, yesterday, the change, tomorrow's estimate and the last update. Spec: [features/F11-market-price-tracking.md](features/F11-market-price-tracking.md). Addition (issue #71, Sprint 3): contributors record **special products** (unusual products seen at a market, e.g. a 30 kg hilsa), breaking news for 3 days, and the landing page opens with a "আজ বাজারে" news slider built from real data (spec §8). |
| R12 | Farmers can find nearby markets. | **F12: Market Location and Distance.** The system displays recorded markets on a map. Farmers can use their current location or enter a location to view nearby markets and approximate distances. | Farmer, Buyer | Model: Market (coordinates), MarketPrice (what a market trades)<br>View: MarketPages (`resources/views/markets/`)<br>Controller: MarketLocationController | Sprint 2 | Completed (Jarif, issue #64, PR #65): markets on a Leaflet + OpenStreetMap map; the location by typed place, "Use my location" or a map click; nearby markets with the road distance (OSRM) and a journey time with typical traffic for the departure time; what each market trades (F11 prices of the last 30 days) with a filter; a page per market. Straight-line distance, labelled, when routing is unavailable. Spec: [features/F12-market-location-distance.md](features/F12-market-location-distance.md). |
| R13 | Farmers can compare selling prices between markets. | **F13: Market Price Comparison.** Users can select a crop and compare its price per kilogram across markets. Each result shows the market and update date. | Farmer, Buyer | Model: Market, MarketPrice<br>View: PriceComparisonPage (`resources/views/market-prices/compare.blade.php`)<br>Controller: PriceComparisonController | Sprint 3 | Completed (Jarif, issue #74): one F11 product's latest actual price at every market (all 34 products, in their unit), highest first to sell or cheapest first to buy, wholesale or retail never mixed; prices older than 7 days listed apart; the gap from the best price and Highest/Lowest badges. **Addition (team agreed):** with the visitor's location (typed, map pin or the browser's), the road distance, journey time and what the deal is worth after transport (wholesale: goods ৳500 per tonne per km + the person's trip one way at ৳40 per km; retail, up to 20 units: the trip there and back), ordered most profitable first. Spec: [features/F13-market-price-comparison.md](features/F13-market-price-comparison.md). |
| R14 | Farmers can review past crop prices. | **F14: Market Price Trends.** Users can select a crop, market, and time period. The system displays saved prices in a simple chart or table to help users understand price changes. | Farmer, Buyer | Model: MarketPrice<br>View: PriceTrendPage (`resources/views/market-prices/trends.blade.php`)<br>Controller: PriceTrendController | Sprint 4 | Completed (Jarif, issue #86): one F11 product (all 34, in their unit) at one market, wholesale or retail never mixed, over the last 7, 30 or 90 days or 1 year; one saved price per day in a chart and a table, with the change, lowest, highest and average; days without a price are never filled in. Details in [features/F14-market-price-trends.md](features/F14-market-price-trends.md) |

### Crop and Animal Health Guidance

| Req. ID | Requirement | Feature ID and Description | Actor | MVC Components Touched | Sprint Completed | Status |
| --- | --- | --- | --- | --- | --- | --- |
| R15 | Farmers can receive general guidance from basic soil observations. | **F15: Soil-Based Fertilizer Guidance.** Farmers describe soil color, moisture, texture, and the crop they grow. They may add a photo. AI provides general soil-care and fertilizer suggestions. These observations do not provide exact nutrient measurements. | Farmer | Model: SoilGuidanceRecord<br>View: SoilGuidancePages (`resources/views/guidance/soil/`)<br>Controller: SoilGuidanceController<br>Services: SoilGuidanceService, GeminiClient | Sprint 1 | Completed in staging (Mehrab, PR #23, issue #22): form, private photo, Gemini request, checked result, history, failure messages and limited retries; 90 automated tests with a faked AI service; live Gemini requests verified on 2026-11-14 (text, photo, Bangla). Gemini still has to be confirmed with the faculty (§2.5c). Spec: [features/F15-soil-fertilizer-guidance.md](features/F15-soil-fertilizer-guidance.md). |
| R16 | Farmers can get guidance about possible crop diseases and pests. | **F16: Crop Disease Identification.** Farmers upload crop photos and describe the problem. AI suggests possible diseases or pests and basic care options. Results are presented as guidance rather than a confirmed diagnosis. | Farmer | Model: CropHealthRecord<br>View: CropHealthPages (`resources/views/guidance/crop-health/`)<br>Controller: CropHealthController<br>Services: CropHealthService, GeminiClient | Sprint 2 | Completed (Sajedul, PR #47): the farmer describes a sick crop and adds one required photo; Gemini returns preliminary guidance, never a confirmed diagnosis (what can be seen, up to three possible problems with how to check them, safe first steps, prevention, when to contact an agriculture officer); an unclear or non-crop photo gets only fixed advice; private history, owner-only photo, limited retries, and an F19 treatment record can be started from a check. Not done: faculty approval of the Gemini API is pending ([third-party.md](third-party.md)). Spec: [features/F16-crop-disease-identification.md](features/F16-crop-disease-identification.md). |
| R17 | Farmers can get basic guidance about animal health problems. | **F17: Animal Health Guidance.** Farmers enter symptoms and may upload photos of cows or goats. AI suggests possible causes and basic care guidance. Farmers can use the veterinary service feature to seek professional help. | Farmer | Model: AnimalHealthRecord<br>View: AnimalHealthPages (`resources/views/guidance/animal-health/`)<br>Controller: AnimalHealthController<br>Services: AnimalHealthService, AnimalHealthUrgencyService, GeminiClient | Sprint 2 | Completed (Sajedul, PR #59): the farmer describes a sick cow or goat (signs, duration, eating, drinking, description, optional photo); fixed rules in the application set the urgency, and an emergency sends the farmer to a veterinarian without asking the AI; otherwise Gemini gives preliminary guidance, labelled as AI-written, never a diagnosis; links to the F18 vet directory and an F19 treatment form; private history and limited retries. Not done: faculty approval of the Gemini API, and review of the Bangla text and of the urgency rules by a fluent reader and a veterinary professional. Spec: [features/F17-animal-health-guidance.md](features/F17-animal-health-guidance.md). |
| R18 | Farmers can find veterinarians and request farm visits. | **F18: Veterinary Search and Visit Requests.** Farmers can search veterinarians by area or animal type and send a visit request. Veterinarians can accept or decline. | Farmer, Veterinarian | Model: VeterinarianProfile, VisitRequest<br>View: VeterinaryDirectoryPages<br>Controller: VeterinarianController, VisitRequestController | Sprint 1 | Completed (Sajedul, issue #32, PRs #31 and #34; Bangla for the pages in #36): vets keep a profile and choose whether it is listed; farmers search listed vets by district, animal and name, see phone and email, and send a farm-visit request; the vet accepts or declines, the farmer can cancel a pending request; feature tests. Spec: [features/F18-veterinary-services.md](features/F18-veterinary-services.md). |
| R19 | Farmers can keep treatment notes and follow-up dates. | **F19: Treatment History and Reminders.** Farmers can save crop and animal health problems, treatment notes, and follow-up dates. They can review past records and receive reminders inside the website. | Farmer | Model: TreatmentRecord, Reminder<br>View: TreatmentHistoryPages (`resources/views/treatments/`, `resources/views/reminders/`)<br>Controller: TreatmentController, ReminderController | Sprint 1 | Completed (Sajedul, issue #39, PRs #33 and #34): farmers keep crop and animal treatment records with an optional follow-up date; a follow-up creates an in-site reminder at `/reminders` that can be marked done; only the owner can see or change a record; Bangla; feature tests. Spec: [features/F19-treatment-history.md](features/F19-treatment-history.md). |

### Agricultural Worker Booking and Bangla Support

| Req. ID | Requirement | Feature ID and Description | Actor | MVC Components Touched | Sprint Completed | Status |
| --- | --- | --- | --- | --- | --- | --- |
| R20 | Farmers can advertise jobs, and workers can find suitable work. | **F20: Farm Job Posting and Search.** Farmers can post jobs with the work type, location, date, required workers, wages, and meal or transport details. Workers can search and filter available jobs. | Farmer, Agricultural Worker | Model: FarmJob<br>View: FarmJobPages (`resources/views/farm-jobs/`)<br>Controller: FarmJobController | Sprint 1 | Completed in staging (Mehrab, PR #11). Applying for jobs is F21. |
| R21 | Farmers can book individual workers or groups. | **F21: Worker Booking and Wage Negotiation.** Workers can apply individually or through a group leader. Farmers and workers can agree on daily, task-based, or unit-based wages. Farmers confirm bookings, and the system prevents bookings beyond the required worker count. | Farmer, Agricultural Worker | Model: JobApplication, WorkerGroup, Booking (with WorkerGroupMember, JobApplicationWorker, WageOffer)<br>View: WorkerBookingPages (`resources/views/worker-booking/`)<br>Controller: JobApplicationController, WorkerGroupController, BookingController | Sprint 2 | Completed in staging (Mehrab, issue #60, PR #61). Spec and evidence: [features/F21-worker-booking.md](features/F21-worker-booking.md). Workers apply alone or through a group leader (members join by accepting an invitation; the roster is copied when applying); both sides take turns to accept or counter daily, task (per worker or whole group) or unit wages, with full offer history; the farmer confirms agreed applications under a job-row lock, never past the required workers and never part of a group. Issue #119 added cancellation and completion. Issue #136 adds private in-app alerts for applications, wage decisions and booking changes. |
| R22 | Farmers and workers can report job-related complaints. | **F22: Job Complaint Handling.** Farmers and workers can submit complaints linked to a job or booking. Administrators can review complaints, record their response, and update the complaint status. Users can view the response. | Farmer, Agricultural Worker, Administrator | Model: Complaint, ComplaintUpdate, Booking<br>View: ComplaintPages (`resources/views/complaints/`)<br>Controller: ComplaintController, Admin\ComplaintController | Sprint 3 | Completed in staging (Mehrab, issue #67, PR #68). Spec and evidence: [features/F22-job-complaints.md](features/F22-job-complaints.md). A job's farmer, anyone who applied for it or was on an application's roster, and a booking's farmer, applicant and booked workers can report a problem; the complaint is private to its author and administrators; administrators answer and move it submitted → under review → resolved, with an append-only history, a stale-form check and a conflict-of-interest rule. Issue #136 adds private alerts for eligible administrators and authors. |
| R23 | Users can perform main tasks and searches through Bangla speech. | **F23: Bangla Voice Commands and Spoken Forms.** Users can search and complete supported main tasks through Bangla voice input. The system can read prompts and results aloud. Users confirm spoken form details before submission. | Users of supported voice features | Model: Data model for the selected task<br>View: BanglaVoiceControls<br>Controllers: MarketPriceController, FarmJobController | Sprint 4 | Implemented (Mehrab, #90, PR #92). [Bangla commands, spoken market prices and job posting with read-back](features/F23-bangla-voice.md). Tested in Chrome. |
| R24 | Users can access a simple Bangla interface on slow connections. | **F24: Picture-Based Bangla Interface and Low-Data Mode.** The website uses Bangla text, large buttons, and clear icons. Low-data mode reduces image sizes. Saved form progress helps users continue unfinished forms after a connection problem. | All Users | Model: UserPreference<br>View: SharedBanglaLayouts<br>Controller: UserPreferenceController | Mehrab Hossain Nizami | In progress (low-data mode built; picture-based interface and saved form progress not started) |

### Agricultural Product Sales and Online Payments

| Req. ID | Requirement | Feature ID and Description | Actor | MVC Components Touched | Sprint Completed | Status |
| --- | --- | --- | --- | --- | --- | --- |
| R25 | Agricultural product sellers can sell farming supplies through the platform. | **F25: Agricultural Product Sales.** Sellers can manage products, prices, stock, and received orders. Buyers can search products and use a cart for small orders at fixed prices. Bulk orders allow offers and counteroffers within the seller's minimum price limit. Order cancellation follows the rule in F5. | Agricultural Product Seller, Buyer, Farmer | Model: AgriculturalProduct, Cart, Order, PriceOffer<br>View: AgriculturalProductPages<br>Controller: AgriculturalProductController | Sprint 1, completed in Sprint 4 | Completed (Jarif, PR #20 and issue #96): seller products with price, stock, private bulk settings and a photo, and the public shop with search. Bulk offers and counteroffers on products are built by F3, and the cart, orders, received orders (`seller.orders.*`) and the cancellation rule by F5 (Emon, Sprint 3). Delivery costs and checkout charges are built by F4 (Jarif, Sprint 4). Spec: [features/F25-agricultural-product-sales.md](features/F25-agricultural-product-sales.md). |
| R26 | Users can test online payments for crop and product orders. | **F26: Online Payment Processing.** Users can pay through the selected provider's test environment. The system records payment attempts and checks the provider's response before marking an order as paid. It shows success, failure, or cancellation. No real money is transferred during testing. | Buyer, Farmer | Model: Payment, Order<br>View: PaymentPages (`resources/views/payments/`, `resources/views/orders/`)<br>Controller: PaymentController | Not assigned | In progress (Jarif, issue #113): built, and tried with card payments in the real SSLCommerz sandbox on a local copy; the faculty approved SSLCommerz. Not working on the live site: the server cannot connect to the SSLCommerz sandbox (connection timed out, 20 Dec 2026). Still open: that connection, and the release of a fix to "Check again". Spec: [features/F26-online-payments.md](features/F26-online-payments.md) |

### 4.1 Feature Count Summary

| Item | Value |
| --- | --- |
| Minimum features required (per Project Outline) | 20 |
| Total features listed in Section 4 above | 26 |
| Total features fully completed ("Done") | none |

## 5. External Interface Requirements (Optional)

| Interface Type | Description |
| --- | --- |
| User Interface | |
| Hardware Interface | |
| Software Interface (APIs, third-party services) | |
| Communication Interface | |

## 6. Non-Functional Requirements (Optional)

| Category | Requirement |
| --- | --- |
| Performance | |
| Security | |
| Usability | |
| Reliability / Availability | |
| Scalability | |

## 7. Sprint History and Review Ceremony Log

Record the goals and attainment shared during each weekly sprint review ceremony, per the Project Outline.

| Sprint | Goals Set (Start of Week) | Attainment Reported (End of Week) | Features Completed This Sprint |
| --- | --- | --- | --- |
| Sprint 1 (deadline 14 Nov 2026) | | | |
| Sprint 2 (deadline 5 Dec 2026) | | | |
| Sprint 3 (deadline 13 Dec 2026) | | | |
| Sprint 4 (deadline 20 Dec 2026) | **Jarif** (as confirmed on 18 Dec): build F14 (price trends as a chart and a table); build F4 (delivery choice and the full cost before confirming); finish the last open part of F25, a Sprint 1 feature: the delivery cost at checkout. | **Jarif:** all three goals met and live: F14 (#87) and F4 (#97), which also finished the last open part of F25. Also done: address and phone numbers on orders (#109), type-to-search in long dropdowns (#94), seller names, tick boxes and item count in the cart (#111). **Not finished:** F26 (#114), started on 20 Dec in addition to the goals. It is built and released, card payments in the real SSLCommerz sandbox worked on a local copy, and the faculty approved SSLCommerz. On the live site it does not work yet: the store was set there on 20 Dec, but the server's connection to the SSLCommerz sandbox times out. Open: that connection, and the release of a fix to "Check again", which misread SSLCommerz's answer (issue #113). | **Jarif:** F4, F14 |

### 7.1 Deviations and Lessons Learned

*[Briefly explain any sprint where attainment did not match the planned goals, why it happened, and what was
adjusted for the following sprint.]*

## 8. Testing Summary

*[Briefly describe how each major feature was tested (manual testing steps, sample test cases, or automated tests).
A short table or list is acceptable.]*

## 9. AI Tool Usage Disclosure

Per the Project Outline's AI-Assisted Development Policy, disclose every instance where a generative AI tool was
used during development. Leave the table empty (do not delete it) if no AI tool was used. Day-to-day entries are
kept in [ai-usage.md](ai-usage.md) and summarised here for submission.

| Feature / Task | AI Tool Used | How It Was Used (be specific) | I Can Fully Explain This Code (Yes/No) |
| --- | --- | --- | --- |
| | | | |

*[By submitting this document, you confirm that you are able to personally explain, modify, and debug every piece
of code listed above during your viva.]*

## 10. Individual Contribution Summary

*[Summarize your own work: which features you implemented, approximate time spent per sprint, and any challenges
you solved independently. If you collaborated with your group on non-code matters (e.g. idea discussion), state
that clearly and distinguish it from your individual implementation work.]*

## 11. Pre-Submission Checklist

| Checklist Item | Confirmed (Yes/No) |
| --- | --- |
| The application implements the MVC architecture | |
| At least 20 features are listed and each is correctly counted per the granularity rule | |
| No forbidden framework (e.g. Django, Flask as primary backend) was used | |
| All four sprints' goals and attainment are recorded in Section 7 | |
| The GitHub repository is up to date and the section faculty is added as a collaborator | |
| The AI Usage Disclosure table (Section 9) is complete and honest | |
| I can personally explain and defend every feature listed in this document during the viva | |

---

## Revision log

| Date | Change | By |
| --- | --- | --- |
| 2026-12-21 | #136 adds in-app alerts to F21 for applications to F20 jobs, wage negotiation and booking changes. F22 now alerts eligible administrators on submission and authors on updates. Complaint text stays off the bell. The team agreed to the F22 change as confirmed by Mehrab. | Mehrab (with Codex) |
| 2026-12-20 | F24 started by Mehrab with low-data mode only. The setting is a column on `users` beside the language, not a separate `UserPreference` model, so pages need no extra query. Detail pages show the small photo copy with a link to the full one; the AI guidance pages keep no small copy, so they show only the link. Signed-in users only. Still open: the picture-based interface and saved form progress. | Mehrab (with Claude Code) |
| 2026-12-20 | F26 started by Jarif (issue #113) with the SSLCommerz sandbox from §3.2. Scope decisions: the buyer can pay after the seller starts processing, the saved total only, card or mobile or internet banking on the provider's page, optional, no refunds and no payout to the seller. The R26 requirements are unchanged. To be agreed with the team and confirmed with the faculty. | Jarif (with Claude Code) |
| 2026-12-20 | SSLCommerz approved by the faculty for F26, as reported by Jarif. Card payments tried in its real sandbox. | Jarif (with Claude Code) |
| 2026-12-20 | **Addition to F4** (issue #108, Jarif): when someone delivers, the buyer gives a full address at checkout, and the two sides of a placed order see each other's name and phone number until it is cancelled. This changes the "no names or phone numbers" rule of F1, F2, F3 and F25 for placed orders only. The cart also shows the seller's name (not the phone), and the buyer ticks which of one seller's items to order. No feature added or removed. Details in [features/F4-delivery-and-cost-calculation.md](features/F4-delivery-and-cost-calculation.md) (D9, D10). | Jarif (with Claude Code) |
| 2026-12-20 | **Addition to F21** (issue #119, Mehrab): a confirmed booking can be cancelled with a reason until the day before the work; both sides can record that the work is finished and its final wage (no payment); wage offers expire after 48 hours; the usual agreed wage is shown. Cancelling was out of scope before. The R21 requirements are unchanged. Details in [features/F21-worker-booking.md](features/F21-worker-booking.md) §9.3 to §9.6. No feature added or removed. | Mehrab (with Claude Code) |
| 2026-12-19 | **F21 rule change** (Mehrab): a worker can have only one confirmed booking per work date, which was not checked before. F21 also shows which applications wait for the farmer or the worker. Details in [features/F21-worker-booking.md](features/F21-worker-booking.md) §9.1 and §9.2. No feature added or removed. | Mehrab (with Claude Code) |
| 2026-12-19 | F23 uses the Gemini API for transcription where browser speech recognition fails, such as on iPhone (#103). Chrome keeps its faster built-in service. The R23 requirements are unchanged. Faculty confirmation of Gemini is still pending. | Mehrab (with Claude Code) |
| 2026-12-19 | F23 started in Sprint 4 (#90). Trial browser speech for market prices. The R23 requirements are unchanged. | Mehrab (with Codex) |
| 2026-12-19 | F4 assigned to Jarif (Sprint 4, issue #96) and completed, which also completes F25 (its last open part was delivery costs at checkout). Scope decisions: the delivery charge depends on weight and on same or another district, with project rates, not a courier's; pickup and buyer-arranged transport cost nothing here; F1 and F25 forms now require the farmer's or seller's district; orders placed before F4 stay goods only. No feature added or removed. Details in [features/F4-delivery-and-cost-calculation.md](features/F4-delivery-and-cost-calculation.md). | Jarif (with Claude Code) |
| 2026-12-18 | F14 assigned to Jarif (Sprint 4, issue #86) and completed. Scope note: like F11 and F13, it covers all 34 F11 products in their own unit, not only crops. It shows both a chart and a table (the SRS asks for one of them), one market and one price type at a time, for four fixed periods. No forecasts. No feature added or removed. Details in [features/F14-market-price-trends.md](features/F14-market-price-trends.md). | Jarif (with Claude Code) |
| 2026-12-08 | **Markets across the country** (issue #78, Jarif): 40 markets added, 5 in each of the 8 divisions (49 in total), with Bangla names and coordinates checked on OpenStreetMap, so F11, F12 and F13 cover the whole country. F13 now routes every ranked market by road (25 per routing request). Reference data and a fix; no feature added or removed and no scope change. Details in [features/F12-market-location-distance.md](features/F12-market-location-distance.md) §4. | Jarif (with Claude Code) |
| 2026-12-08 | F16 and F17 assigned to Sajedul as agreed by the team, and their status recorded: both completed in Sprint 2 (PRs #47 and #59, merged 5 Dec 2026), as their specs describe. The rows had still said "Not assigned / Planned". No feature added or removed; no scope change. | Mehrab (with Claude Code) |
| 2026-12-08 | F13 assigned to Jarif (Sprint 3, issue #74) and completed. **Scope change** agreed by the team: F13 compares all 34 F11 products in their own unit (not only crops per kilogram), and adds **transport**: with the visitor's location (F12's typed place, map pin or browser location), each market shows the road distance, the journey time and what the deal is worth after transport (wholesale: the goods one way at ৳500 per tonne per km plus the person's own trip one way at ৳40 per km; retail: the person's trip there and back, for up to 20 units), and the markets are ordered most profitable first. Both rates are editable estimates; journey time is never turned into money; the location is not stored. Decisions in [features/F13-market-price-comparison.md](features/F13-market-price-comparison.md). No route added or removed; the comparison page is limited to 30 pages a minute per visitor. No feature added or removed. | Jarif (with Claude Code) |
| 2026-12-06 | **Scope addition to F11** requested and agreed by Jarif (Sprint 3, issue #71; decisions in [features/F11-market-price-tracking.md](features/F11-market-price-tracking.md) §8): market price contributors record **special products** (unusual products seen at a market, with an optional photo), shown as breaking news for 3 days on the landing page, the market prices page, the crop marketplace and each market's page; the landing page opens with a **"আজ বাজারে" (Today in the markets)** slider built only from real data (today's F11 prices, tomorrow's estimates, new crop lots, open farm jobs). **Mawa Ghat** added as a 9th market. 8 new routes (see [IA.md](IA.md)). No feature added or removed: this extends F11 and does not count as a new feature. | Jarif (with Claude Code) |
| 2026-12-05 | F22 assigned to Mehrab (Sprint 3, issue #67). Scope decisions in [features/F22-job-complaints.md](features/F22-job-complaints.md): a worker who applied for a job but was never booked may complain about the job (not about a booking); complaints are private to their author and administrators (the job's farmer and a group leader see nothing); statuses submitted, under review and resolved (final; resolving needs a written explanation and changes nothing else); an administrator involved in the job cannot handle its complaints; no attachments, notifications, editing or withdrawal. Design names changed from the SRS row: an append-only `ComplaintUpdate` history and a separate `Admin\ComplaintController`. A demo administrator account was added to the local demo data. | Mehrab (with Claude Code) |
| 2026-12-05 | F12 assigned to Jarif (Sprint 2, issue #64) and completed (PR #65). **Scope additions** agreed by Jarif (decisions in [features/F12-market-location-distance.md](features/F12-market-location-distance.md)): the distance is the **road distance** (OSRM), not only an approximate one; a **journey time with typical traffic** (clear-road time × 2 in rush hour, × 1.5 other daytime, × 1.2 Friday, × 1.1 night: team assumptions, labelled as estimates); places can be typed (Nominatim), set with the current location or clicked on the map; each market shows the product groups with F11 prices recorded there in the last 30 days, with a "Markets that trade" filter. Market coordinates added to `markets`. Leaflet, OpenStreetMap tiles, OSRM and Nominatim recorded in [third-party.md](third-party.md). | Jarif (with Claude Code) |
| 2026-12-05 | F21 assigned to Mehrab (Sprint 2, issue #60, following Jarif's Sprints 2–4 proposal). Scope decisions in [features/F21-worker-booking.md](features/F21-worker-booking.md): group members join only by accepting the leader's invitation; the leader chooses whether they also work; agreeing a wage reserves no place, only the farmer's confirmation does; a group is booked whole or not at all; one live application per person per job; after a booking, the job's required workers cannot go below the booked headcount and its date cannot move. **Not in F21 (agreed):** cancelling confirmed bookings (`bookings.cancel` stays planned) and blocking the same worker on two jobs on one date. Design names changed from the SRS row: one controller per area (applications, groups, bookings) instead of `WorkerBookingController`. | Mehrab (with Claude Code) |
| 2026-12-05 | F9 assigned to Emon (Sprint 4, issue #57, following Jarif's Sprints 2–4 proposal). Scope decisions in [features/F9-inbreeding-warnings.md](features/F9-inbreeding-warnings.md): generations are parents (G1) to great-grandparents (G3); identity is the linked cattle record only (never names, tags or semen text); a relationship is a shared linked ancestor or one animal in the other's family; missing records and an external sire are reported separately and can appear together with a relationship; a warning does not forbid recording, but the recorder must acknowledge it; previews are not stored. F7 is not built, so the in-form check and agent access wait for it; F9 provides the recording contract. No feature added or removed. | Emon (with Claude Code) |
| 2026-12-05 | F5 assigned to Emon (Sprint 3, issue #55, following Jarif's Sprints 2–4 proposal). Scope decisions in [features/F5-cart-order-and-stock-management.md](features/F5-cart-order-and-stock-management.md): one cart for crops and farm supplies that holds no stock; each seller's crops or supplies become one order; confirming takes the stock (listings may now reach 0, "sold out"); a changed price or cart needs a new review; F2 awards and F3 agreements are ordered once each, in full, at their saved price; statuses placed, processing, completed, cancelled; the buyer cancels the whole order only while placed, which returns the exact quantities; goods subtotal only (no delivery fee or payment until F4/F26). `checkout.show/store` (F4's routes) are used for the F5 review and shared with F4. No feature added or removed. | Emon (with Claude Code) |
| 2026-12-04 | F3 assigned to Emon (Sprint 3, issue #53, following Jarif's Sprints 2–4 proposal). Scope decisions in [features/F3-limited-bulk-price-negotiation.md](features/F3-limited-bulk-price-negotiation.md): negotiation covers crop listings and F25 farm supplies; a farmer turns on bulk offers per listing with a public minimum quantity and a private lowest price (existing listings stay fixed price); only the price per unit is negotiated (quantity fixed by the buyer, at least the threshold and at most the stock); both prices inclusive; the two sides take turns with no round limit or expiry; one open negotiation per buyer and item; any change to the item's price, unit, bulk settings or visibility closes open negotiations on the old terms; an agreement saves the price but reserves no stock (F5). One new route: `negotiations.withdraw`. No feature added or removed. | Emon (with Claude Code) |
| 2026-12-03 | F8 assigned to Emon (Sprint 2, issue #51, following Jarif's Sprints 2–4 proposal). Scope decisions in [features/F8-parentage-and-family-tree.md](features/F8-parentage-and-family-tree.md): parents are linked only within the farmer's own herd (archived animals allowed); a parent outside the herd stays as the farmer's own text (for example a semen ID) and existing F6 parent text becomes such an external reference, never matched automatically; a mother must be female and a father male; exact birth dates must be in order; no loops at any depth; the tree shows three generations plus the recorded calves. F6's edit form no longer changes parents (the family tree page does). No feature added or removed. | Emon (with Claude Code) |
| 2026-12-03 | F2 assigned to Emon (Sprint 2, issue #49, following Jarif's Sprints 2–4 proposal of 2 Dec 2026). Scope decisions in [features/F2-crop-search-and-bulk-requests.md](features/F2-crop-search-and-bulk-requests.md): any signed-in account can post a bulk request; the quality filter uses a new farmer-declared sorting grade on crop listings (sorted, mixed, not specified; existing listings are "not specified"); a price filter needs a unit; a farmer offers one published lot for the whole quantity, once per request, with no edit or withdraw in Sprint 2; the buyer selects one offer, which is saved with the agreed terms but reserves no stock (F5) and involves no negotiation (F3); requests expire after their needed-by date (Bangladesh time). No feature added or removed. | Emon (with Claude Code) |
| 2026-11-15 | F18 and F19 recorded as completed in Sprint 1 (Sajedul): both were merged to `staging` on 14 Nov 2026 (PRs #31, #33, #34) and released to `main` (#35). Added issue #32 and the PRs to the Sprint 1 milestone and opened issue #39 for F19, which had no issue. No feature added or removed. | Mehrab (with Claude Code) |
| 2026-11-14 | F18 assigned to Sajedul (Sprint 1, issue #32, PR #31 draft, in progress): added veterinarian_profiles and visit_requests migrations, VeterinarianProfile and VisitRequest models, VeterinarianProfilePolicy and VisitRequestPolicy, VetProfileController, VetDirectoryController, VisitRequestController, VetVisitRequestController, route wiring in routes/modules/health.php, Blade views, and feature tests. | Sajedul (with Claude Code and Gemini) |
| 2026-11-14 | F11 assigned to Jarif (Sprint 1, issue #26) and completed (PR #28). **Scope change** agreed by Jarif: F11 tracks all farm produce, not only crop prices per kilogram (34 products, each with its unit: kg, litre for milk and oil, dozen for eggs); vegetable and fish prices are recorded per session of the day; contributors may add an estimate for tomorrow, shown separately. Decisions in [features/F11-market-price-tracking.md](features/F11-market-price-tracking.md): a minimal shared `markets` table with 8 initial markets (admin management and coordinates come with `/admin/markets` and F12); "delete" withdraws an entry (hidden, kept with a reason) and corrections are logged, so price history is kept. One new route: `contributor.prices.destroy`. Jarif will build F12 and F13 next. | Jarif (with Claude Code) |
| 2026-11-14 | F15 status: completed in staging (PR #23 merged, issue #22 closed). No scope change. | Mehrab (with Claude Code) |
| 2026-11-14 | F15 assigned to Mehrab (Sprint 1, issue #22; first recorded as Sprint 2 by mistake, corrected the same day). Scope decisions in [features/F15-soil-fertilizer-guidance.md](features/F15-soil-fertilizer-guidance.md): the farmer describes what they see (crop as free text; colour, moisture and texture from short lists that include "Not sure"; optional notes; one optional JPG/PNG photo); no laboratory values are asked or produced; the AI service is Gemini as planned in §2.5c, called from the server without a new package; guidance is generated inside the farmer's request (the project has no queue worker) with a time limit, and a failed request can be retried a limited number of times; results are private to the farmer. No feature added or removed. | Mehrab (with Claude Code) |
| 2026-11-14 | F25 assigned to Jarif (Sprint 1, issue #19). Scope decisions in [features/F25-agricultural-product-sales.md](features/F25-agricultural-product-sales.md): categories fertilizer, pesticide, seed, tool, other; units kg, litre, bag, packet, bottle, piece; an approximate public area and at least one delivery arrangement (codes mirror F1's, no fee); zero stock allowed (shown as out of stock); optional bulk offers with a public threshold of at least 2 units and a private lowest price no higher than the fixed price; one optional photo; removal is a soft delete. Cart, checkout, bulk offers and received orders wait for F5, F4 and F3. No feature added or removed. | Jarif (with Claude Code) |
| 2026-11-13 | F6 assigned to Emon (Sprint 1, issue #15). Scope decisions in [features/F6-digital-cattle-profiles.md](features/F6-digital-cattle-profiles.md): age is exact, estimated or unknown (never invented); parents are free text until F8; health history is the farmer's own notes (no diagnosis); "remove" archives instead of deleting, with restore. No feature added or removed. | Emon (with Claude Code) |
| 2026-11-13 | F1 assigned to Emon (Sprint 1, issue #13). Scope decisions recorded in [features/F1-crop-listings.md](features/F1-crop-listings.md): free-text crop/quality/area until shared catalogs exist; units kg, tonne and piece; 1–5 photos; listings can be unpublished and published again; removal is a soft delete. The marketplace page is a storefront whose cart and offer buttons wait for F5 and F3. No feature added or removed. | Emon (with Claude Code) |
| 2026-11-13 | Accounts (supporting, not a counted feature): login uses a Bangladeshi mobile number + password, email optional; roles chosen at sign-up from the §2.3 list (Administrator excluded). F24 groundwork: the header language switch now works (saved per account or per session). F24 itself stays unassigned and Planned. No feature added or removed. | Emon (with Claude Code) |
| 2026-11-12 | Frontend stack: Bootstrap replaced by the Krishi Bondhu design system (custom CSS + Blade components, no framework, no build step) in §2.5, §3.1, §3.2. Route map in [IA.md](IA.md). | Emon (with Claude Code) |
| 2026-11-12 | Transcribed from the PDF to Markdown. Repository link updated from `Project470` to `KrishiBondhu`; database in §3.2 changed from MariaDB to MySQL 8.4 LTS (matching §2.5 and the confirmed setup); tech stack row filled in; architecture figure redrawn as a Mermaid diagram; sprint deadlines added to §7; checklist cross-reference to the AI disclosure corrected to §9. Student IDs and faculty email kept out of the public copy. | Emon (with Claude Code) |
