# GaunGadi --- Product Requirements Document (PRD)

**Product:** GaunGadi\
**Document type:** Product Requirements Document\
**Version:** 1.0\
**Status:** Hackathon MVP specification\
**Prepared:** 10 December 2026\
**Primary market:** Nepal\
**Working tagline:** गाउँदेखि सहरसम्म, सजिलो यात्रा सबैको लागि।

------------------------------------------------------------------------

## 1. Product Overview

GaunGadi is a digital public-transport platform designed to make bus
travel easier, more transparent, and more manageable---especially for
passengers travelling on rural and underserved routes in Nepal.

The platform connects passengers with transport operators through bus
discovery, schedules, fares, seat availability, booking requests,
digital tickets, lost-and-found reporting, complaints, reviews, and bus
location sharing.

GaunGadi has three primary system roles:

1.  **Passenger** --- discovers transport services and manages their
    journeys.
2.  **Yatayat Operator** --- manages its own buses, routes, schedules,
    bookings, lost-and-found cases, and complaints.
3.  **SuperAdmin** --- oversees platform users, operators, transport
    data, complaints, and platform-wide activity.

> **Product principle:** Make essential travel information easy to find,
> make booking status transparent, and give passengers and operators a
> clear way to communicate.

## 2. Problem Statement

In many parts of Nepal, bus information is still distributed through
phone calls, ticket counters, social media posts, or informal local
networks. Passengers may struggle to confirm:

-   Which buses operate on a particular route.
-   Departure times and intermediate stops.
-   Ticket fares and seat availability.
-   Whether a booking request has been accepted.
-   Where a bus is during a journey.
-   How to report a lost item or submit a complaint.

Transport operators may also rely on manual processes to manage buses,
schedules, passenger lists, and booking requests. This can lead to
inconsistent information, avoidable calls, booking confusion, and
limited visibility into service quality.

## 3. Product Vision

Build a simple, accessible, and trustworthy transport platform that
connects passengers and transport operators and can grow to support more
routes and communities across Nepal.

## 4. Goals and Non-Goals

### 4.1 Goals

-   Let passengers find buses by origin, destination, and travel date.
-   Show route, schedule, fare, and seat availability information.
-   Let passengers submit booking requests and track their status.
-   Give operators tools to manage their own transport services.
-   Provide digital tickets after booking approval.
-   Provide structured lost-and-found and complaint workflows.
-   Allow verified trip reviews and ratings.
-   Support consent-based bus location sharing.
-   Give SuperAdmins oversight and moderation tools.
-   Provide a responsive, mobile-first experience with clear
    Nepali-friendly labels.

### 4.2 Non-Goals for the First MVP

The first hackathon release does not need to include:

-   Full online payment gateway integration.
-   Automated refunds to bank accounts or wallets.
-   Nationwide real-time GPS coverage.
-   AI-based route recommendations.
-   Complex fleet accounting, payroll, or inventory.
-   A native Android/iOS application.
-   Automated traffic-police dispatch or emergency response.
-   Guaranteed offline booking without network access.

These may be considered in later releases.

## 5. Target Users and Roles

### 5.1 Passenger

A person who wants to find transport, request a seat, travel, and access
journey-related services.

### 5.2 Yatayat Operator

A registered transport company, bus owner, or authorized
transport-office representative. The operator manages only the buses,
routes, schedules, and bookings assigned to its organization.

**Recommended naming:** Use **Yatayat Operator** in the product
interface rather than just "Yatayat" so users understand that this is an
account role.

### 5.3 SuperAdmin

A platform-level administrator responsible for operator verification,
platform-wide monitoring, moderation, and settings.

### 5.4 Important role boundary

The current specification has three roles. A driver/conductor account is
not a separate required role in the MVP. If live location is
implemented, the operator may share a trip-specific tracking link with
an authorized driver or staff member, or the operator may use an
authorized device. Do not expose an operator's private location or allow
arbitrary users to update a bus location.

## 6. Functional Requirements

Priority definitions:

-   **P0 --- Must have:** Required for a credible MVP.
-   **P1 --- Should have:** Important, but can follow the core booking
    flow.
-   **P2 --- Could have:** Useful enhancement for a later release.

### 6.1 Passenger Features

  ------------------------------------------------------------------------
  ID                Feature           Requirement        Priority
  ----------------- ----------------- ------------------ -----------------
  PAS-01            Registration      Passenger can      P0
                                      create an account  
                                      using required     
                                      identity/contact   
                                      fields.            

  PAS-02            Login/logout      Passenger can      P0
                                      securely log in    
                                      and log out.       

  PAS-03            Bus search        Search by source,  P0
                                      destination, and   
                                      travel date.       

  PAS-04            Bus results       View matching      P0
                                      buses, operator,   
                                      departure time,    
                                      fare, route, and   
                                      remaining seats.   

  PAS-05            Route details     View source,       P0
                                      destination,       
                                      intermediate       
                                      stops, and         
                                      schedule details.  

  PAS-06            Seat availability View a seat layout P0
                                      and distinguish    
                                      available,         
                                      selected, and      
                                      unavailable seats. 

  PAS-07            Seat selection    Select one or more P0
                                      available seats.   

  PAS-08            Booking request   Submit passenger   P0
                                      details and a      
                                      booking request.   

  PAS-09            Booking status    View pending,      P0
                                      approved,          
                                      rejected,          
                                      cancelled, or      
                                      completed status.  

  PAS-10            Digital ticket    View a ticket      P0
                                      after approval,    
                                      including a unique 
                                      booking reference  
                                      and QR code.       

  PAS-11            Ticket access     Reopen or          P1
                                      print/download a   
                                      ticket.            

  PAS-12            Cancellation      Request            P1
                                      cancellation where 
                                      permitted by the   
                                      operator's policy. 

  PAS-13            Lost item report  Report an item     P1
                                      lost, including    
                                      description,       
                                      trip/bus if known, 
                                      date, and contact  
                                      method.            

  PAS-14            Found item report Report an item     P1
                                      found and submit   
                                      it for operator    
                                      review.            

  PAS-15            Claim item        Request to claim   P1
                                      an item, subject   
                                      to verification by 
                                      the responsible    
                                      operator.          

  PAS-16            Complaint         Submit a complaint P1
                                      and select the     
                                      intended           
                                      recipient:         
                                      relevant operator  
                                      or traffic-police  
                                      authority, where   
                                      such a verified    
                                      recipient is       
                                      available.         

  PAS-17            Complaint         View complaint     P1
                    tracking          reference, status, 
                                      response, and      
                                      resolution         
                                      updates.           

  PAS-18            Reviews and       Rate and review an P1
                    ratings           operator/trip      
                                      after a completed, 
                                      verified booking.  

  PAS-19            Live bus location View the location  P2
                                      of a bus on an     
                                      active trip when   
                                      tracking is        
                                      enabled.           
  ------------------------------------------------------------------------

#### Passenger booking status definitions

-   **Pending:** Request submitted; operator has not made a decision.
-   **Approved:** Operator accepted the request; ticket can be issued.
-   **Rejected:** Operator declined the request; reason should be shown
    when provided.
-   **Cancelled:** Booking was cancelled according to the applicable
    policy.
-   **Completed:** Journey has been marked as completed.

A pending request must not be presented as a confirmed ticket.

### 6.2 Yatayat Operator Features

  -------------------------------------------------------------------------
  ID                Feature           Requirement         Priority
  ----------------- ----------------- ------------------- -----------------
  OPR-01            Operator login    Operator can        P0
                                      securely access its 
                                      dashboard.          

  OPR-02            Bus management    Add, edit,          P0
                                      deactivate, and     
                                      view buses          
                                      belonging to the    
                                      operator.           

  OPR-03            Route management  Create and manage   P0
                                      routes, including   
                                      source,             
                                      destination, and    
                                      intermediate stops. 

  OPR-04            Schedule          Create and update   P0
                    management        departure times and 
                                      travel dates.       

  OPR-05            Fare management   Set and update      P0
                                      fares for           
                                      routes/schedules.   

  OPR-06            Seat management   Configure bus       P0
                                      capacity and seat   
                                      layout; manage seat 
                                      status.             

  OPR-07            Booking requests  View booking        P0
                                      requests for the    
                                      operator's own      
                                      schedules.          

  OPR-08            Booking decisions Approve or reject   P0
                                      requests and        
                                      provide a reason    
                                      where appropriate.  

  OPR-09            Passenger details View only the       P0
                                      passenger           
                                      information needed  
                                      to fulfil a         
                                      booking.            

  OPR-10            Booking status    Update eligible     P0
                                      booking/trip        
                                      statuses.           

  OPR-11            Lost-and-found    Review lost/found   P1
                    review            reports associated  
                                      with the operator's 
                                      buses and trips.    

  OPR-12            Lost-and-found    Mark reports as     P1
                    decisions         under review, item  
                                      found, ready for    
                                      claim, returned, or 
                                      closed.             

  OPR-13            Complaint         View and respond to P1
                    management        complaints assigned 
                                      to the operator.    

  OPR-14            Complaint         Update complaint    P1
                    resolution        status and record   
                                      resolution notes.   

  OPR-15            Trip location     Start/stop location P2
                    sharing           sharing for an      
                                      active trip using   
                                      an authorized       
                                      device or staff     
                                      workflow.           

  OPR-16            Dashboard summary View bus, schedule, P1
                                      booking, and basic  
                                      performance         
                                      summaries.          
  -------------------------------------------------------------------------

Operators must not view or modify another operator's buses, schedules,
bookings, passengers, complaints, or lost-and-found cases.

### 6.3 SuperAdmin Features

  ------------------------------------------------------------------------
  ID                Feature           Requirement        Priority
  ----------------- ----------------- ------------------ -----------------
  ADM-01            User management   View, suspend, or  P0
                                      reactivate         
                                      platform users     
                                      subject to policy. 

  ADM-02            Operator approval Review operator    P0
                                      applications and   
                                      approve, reject,   
                                      or suspend         
                                      operators.         

  ADM-03            Bus verification  Review submitted   P1
                                      bus details and    
                                      mark them verified 
                                      or rejected.       

  ADM-04            Route oversight   View and moderate  P1
                                      platform routes.   

  ADM-05            Booking           Monitor booking    P1
                    monitoring        activity across    
                                      the platform.      

  ADM-06            Platform          View counts and    P1
                    analytics         trends for users,  
                                      operators, buses,  
                                      routes, and        
                                      bookings.          

  ADM-07            Complaint         View complaints,   P0
                    oversight         route them to the  
                                      appropriate        
                                      recipient, and     
                                      monitor            
                                      resolution.        

  ADM-08            Lost-and-found    Review escalated   P1
                    oversight         or disputed        
                                      lost-and-found     
                                      reports.           

  ADM-09            Review moderation Hide or            P1
                                      investigate        
                                      abusive, spam, or  
                                      policy-violating   
                                      reviews.           

  ADM-10            Platform settings Manage basic       P2
                                      platform settings  
                                      and content.       

  ADM-11            Audit history     View important     P1
                                      administrative     
                                      actions and        
                                      changes.           
  ------------------------------------------------------------------------

## 7. Core User Workflows

### 7.1 Passenger Booking Workflow

1.  Passenger opens GaunGadi.
2.  Passenger registers/logs in, or searches publicly if guest search is
    enabled.
3.  Passenger selects source, destination, and travel date.
4.  System shows matching active schedules.
5.  Passenger opens a schedule and checks route, fare, and seats.
6.  Passenger selects available seat(s).
7.  Passenger enters required passenger/contact details.
8.  Passenger submits a booking request.
9.  System creates a **Pending** booking and temporarily holds the
    selected seat(s) for a defined period.
10. Operator reviews the request.
11. If approved, the booking becomes **Approved** and a digital
    ticket/QR code is generated.
12. If rejected or the temporary hold expires, the seat is released and
    the passenger is informed.
13. Passenger can view the booking status and ticket in their account.

### 7.2 Operator Onboarding Workflow

1.  Operator submits registration and organization/contact details.
2.  Operator submits required verification information.
3.  SuperAdmin reviews the application.
4.  SuperAdmin approves or rejects the operator.
5.  Approved operator can access the dashboard.
6.  Operator adds buses, routes, fares, and schedules.
7.  Bus/route information is verified where required before public
    listing.

### 7.3 Lost-and-Found Workflow

1.  Passenger submits a lost-item or found-item report.
2.  System creates a report reference and sets status to **Submitted**.
3.  Report is routed to the relevant operator when a bus/trip is
    identified.
4.  Operator reviews the report and updates its status.
5.  Passenger may submit a claim with identifying details.
6.  Operator verifies ownership before arranging return.
7.  Report is marked **Returned/Resolved** or **Closed**.

Do not publicly display sensitive personal contact information or
detailed identifying information about a valuable item. The operator
should verify the claimant before returning an item.

### 7.4 Complaint Workflow

1.  Passenger selects a complaint category and provides a description.
2.  Passenger selects the intended recipient: operator or traffic-police
    authority.
3.  System creates a complaint reference.
4.  If the selected recipient is a registered platform operator, the
    complaint is assigned to that operator.
5.  If the selected recipient is a traffic-police authority, the system
    may record and route the complaint only where a verified official
    recipient or integration exists. Otherwise, clearly label it as a
    recorded report, not an officially delivered police complaint.
6.  Recipient reviews and responds.
7.  Passenger can track status.
8.  SuperAdmin monitors unresolved or escalated complaints.

**Important:** Do not claim that GaunGadi is officially integrated with
Nepal Traffic Police unless a real agreement/integration exists. In the
MVP, use a clear "Traffic Police report" or "authority referral" label
and disclose what actually happens after submission.

### 7.5 Review Workflow

1.  Passenger has an approved booking marked completed.
2.  Passenger can submit a rating and optional review.
3.  System checks that the passenger is eligible and has not already
    reviewed the same trip.
4.  Review is published or queued for moderation according to platform
    policy.
5.  SuperAdmin can investigate abusive or spam content.

### 7.6 Live Bus Location Workflow

1.  Operator enables tracking for a specific active trip.
2.  An authorized device/staff member grants location permission.
3.  Location updates are associated with the trip and bus.
4.  Passenger with access to that trip can view the latest location and
    update time.
5.  Tracking stops when the trip ends or the operator disables it.

The interface must show when the location was last updated. If location
is stale or unavailable, show "Location unavailable" or "Last updated at
..."; never show an old coordinate as live.

## 8. Business Rules

### 8.1 Booking and Seat Rules

-   A seat can have only one active reservation/confirmed booking for a
    given schedule.
-   The backend---not just the frontend---must validate seat
    availability.
-   Use a database transaction or equivalent atomic operation to prevent
    two passengers booking the same seat.
-   Pending seat holds must expire after a configured time.
-   Rejected, cancelled, or expired bookings release their seats.
-   Approved bookings retain their seats until cancellation or trip
    completion.
-   Fare shown at booking time should be stored with the booking so
    later fare changes do not alter an existing ticket.
-   Only approved bookings receive confirmed digital tickets.
-   QR codes must contain a non-guessable ticket/booking token, not
    exposed private passenger data.

### 8.2 Ownership and Access Rules

-   Operators can manage only records belonging to their organization.
-   Passengers can view and manage only their own profile, bookings,
    complaints, and reports, except for public route/schedule data.
-   SuperAdmin access must be protected and logged.
-   Role checks must be enforced on the server/database, not only by
    hiding frontend buttons.

### 8.3 Cancellation Rules

-   Each operator or schedule may have a cancellation policy.
-   Show the policy before the passenger confirms a cancellation
    request.
-   MVP may support cancellation requests and operator decisions without
    automated payment refunds.
-   Record who initiated cancellation, when, and the reason/status.

### 8.4 Reviews

-   Only passengers with a completed booking can review the relevant
    trip/operator.
-   Limit duplicate reviews per booking.
-   Provide a moderation/reporting mechanism.

### 8.5 Location Privacy

-   Ask for explicit location permission before sharing a device's
    location.
-   Share location only for an active trip and authorized purpose.
-   Do not expose driver/staff personal details.
-   Limit location history retention and access.
-   Provide a clear stop-sharing control.
-   Never imply GPS accuracy or continuous tracking if updates are
    intermittent.

## 9. Suggested Information Architecture / Main Screens

### Public and Passenger Screens

-   Landing page / Home
-   Search buses
-   Search results
-   Bus and route details
-   Seat selection
-   Passenger details and booking request
-   Booking confirmation/status
-   My bookings
-   Digital ticket
-   Lost & Found
-   Submit complaint
-   My complaints
-   Reviews
-   Live bus tracking
-   Passenger profile and settings

### Yatayat Operator Screens

-   Operator login
-   Operator dashboard
-   My buses
-   Add/edit bus
-   Routes and stops
-   Schedules and fares
-   Seat layout/availability
-   Booking requests
-   Passenger manifest
-   Lost & Found inbox
-   Complaint inbox
-   Trip location sharing
-   Reports/profile

### SuperAdmin Screens

-   Admin login
-   Platform dashboard
-   User management
-   Operator applications and verification
-   Bus verification
-   Route oversight
-   Booking monitoring
-   Complaint management
-   Lost-and-found escalation
-   Review moderation
-   Platform settings
-   Audit log

## 10. Suggested Database Design

The following is a logical starting schema. Exact column types and
relationships should be finalized during implementation.

### Core tables

  -----------------------------------------------------------------------
  Table                               Important fields / purpose
  ----------------------------------- -----------------------------------
  `profiles`                          `id`, `full_name`, `phone`, `role`,
                                      `status`, `created_at`

  `operators`                         `id`, `profile_id`,
                                      `organization_name`,
                                      `contact_details`,
                                      `verification_status`

  `buses`                             `id`, `operator_id`, `bus_name`,
                                      `registration_number`, `capacity`,
                                      `bus_type`, `verification_status`,
                                      `active`

  `routes`                            `id`, `operator_id`, `source`,
                                      `destination`,
                                      `estimated_duration`, `active`

  `route_stops`                       `id`, `route_id`, `stop_name`,
                                      `stop_order`, `estimated_time`

  `schedules`                         `id`, `bus_id`, `route_id`,
                                      `travel_date`, `departure_time`,
                                      `arrival_time`, `fare`, `status`

  `seats`                             `id`, `bus_id`, `seat_number`,
                                      `seat_type`, `active`

  `bookings`                          `id`, `passenger_id`,
                                      `schedule_id`, `booking_reference`,
                                      `status`, `total_fare`,
                                      `created_at`, `hold_expires_at`

  `booking_seats`                     `id`, `booking_id`, `schedule_id`,
                                      `seat_id`, `fare_at_booking`,
                                      `status`

  `tickets`                           `id`, `booking_id`, `ticket_token`,
                                      `issued_at`, `status`
  -----------------------------------------------------------------------

### Supporting tables

  -----------------------------------------------------------------------
  Table                               Important fields / purpose
  ----------------------------------- -----------------------------------
  `lost_found_reports`                `id`, `reporter_id`, `operator_id`,
                                      `schedule_id`, `report_type`,
                                      `description`, `status`,
                                      `created_at`

  `lost_found_claims`                 `id`, `report_id`, `claimant_id`,
                                      `claim_details`, `status`,
                                      `reviewed_by`

  `complaints`                        `id`, `passenger_id`,
                                      `recipient_type`, `operator_id`,
                                      `category`, `description`,
                                      `status`, `reference_number`

  `complaint_updates`                 `id`, `complaint_id`, `actor_id`,
                                      `message`, `status`, `created_at`

  `reviews`                           `id`, `booking_id`, `passenger_id`,
                                      `operator_id`, `rating`, `comment`,
                                      `moderation_status`

  `trips`                             `id`, `schedule_id`, `status`,
                                      `tracking_enabled`, `started_at`,
                                      `ended_at`

  `bus_locations`                     `id`, `trip_id`, `latitude`,
                                      `longitude`, `recorded_at`,
                                      `source_user_id`

  `notifications`                     `id`, `user_id`, `type`, `title`,
                                      `message`, `read_at`, `created_at`

  `audit_logs`                        `id`, `actor_id`, `action`,
                                      `entity_type`, `entity_id`,
                                      `created_at`
  -----------------------------------------------------------------------

### Data modelling notes

-   Keep `operators` separate from `profiles`; one operator organization
    may eventually have multiple authorized staff accounts.
-   Store route stops in `route_stops` rather than as one
    comma-separated string.
-   A schedule connects a bus to a route on a particular date/time.
-   A booking may contain multiple seats; therefore use `booking_seats`.
-   Enforce uniqueness/locking for active seat reservations at the
    database level.
-   Use a secure random token for QR ticket validation.
-   Keep location updates separate from the bus record and associate
    them with a trip.
-   Avoid storing unnecessary sensitive passenger data.

## 11. Suggested Technical Architecture

A practical hackathon architecture:

-   **Frontend:** React + Vite + Tailwind CSS.
-   **Backend and database:** Supabase (PostgreSQL, Auth, APIs, Row
    Level Security).
-   **Maps:** Leaflet + OpenStreetMap, subject to tile-provider usage
    terms.
-   **QR tickets:** A React QR-code library.
-   **Hosting:** Vercel or another suitable frontend host; Supabase for
    backend services.
-   **Notifications:** In-app notifications first; SMS/email can be a
    later integration.

### High-level architecture

``` text
Passenger Web App       Yatayat Dashboard       SuperAdmin Dashboard
        \                       |                       /
                         React Frontend
                                |
                     Authentication / API
                                |
                      Supabase Services
                                |
        PostgreSQL + Row Level Security + Storage
                                |
       Bookings | Buses | Routes | Complaints | GPS
```

## 12. Security, Privacy, and Trust Requirements

-   Use secure authentication and role-based authorization.
-   Enable Supabase Row Level Security on all user- and
    operator-specific tables.
-   Never rely only on frontend role checks.
-   Validate all user input on the server.
-   Protect operator and admin accounts with strong authentication.
-   Do not expose service-role keys in frontend code.
-   Limit passenger data visibility to authorized operators and
    legitimate booking needs.
-   Use secure, non-guessable ticket tokens.
-   Validate QR tickets against the backend; a QR image alone is not
    proof of validity.
-   Rate-limit sensitive actions where possible.
-   Keep audit logs for operator verification, booking decisions,
    complaint changes, and administrative actions.
-   Obtain consent for location sharing and explain who can see the
    location.
-   Provide a way to report inappropriate reviews or abuse.
-   Use HTTPS in production.

## 13. Non-Functional Requirements

  -----------------------------------------------------------------------
  Area                                Requirement
  ----------------------------------- -----------------------------------
  Usability                           Mobile-first, simple navigation,
                                      readable text, clear status labels.

  Accessibility                       Good contrast, keyboard-accessible
                                      controls, labels for form fields.

  Performance                         Search and primary screens should
                                      load quickly on ordinary mobile
                                      connections.

  Reliability                         Booking and seat updates must be
                                      validated by the backend.

  Security                            Enforce authentication,
                                      authorization, and data isolation.

  Compatibility                       Support current major mobile and
                                      desktop browsers.

  Language                            Design to support Nepali and
                                      English labels.

  Low connectivity                    Cache non-sensitive public route
                                      information where feasible; clearly
                                      indicate when data may be stale.

  Transparency                        Display booking status and
                                      last-updated time for live
                                      location.
  -----------------------------------------------------------------------

## 14. MVP Scope and Delivery Priority

The project has a broad feature set. To avoid an incomplete demo,
implement in stages.

### Phase 1 --- Core Hackathon MVP (P0)

1.  Passenger registration/login.
2.  Search buses by source, destination, and date.
3.  Bus listing with route, schedule, fare, and seats.
4.  Seat selection.
5.  Booking request.
6.  Operator dashboard to add buses/routes/schedules.
7.  Operator approve/reject booking.
8.  Booking status and digital ticket/QR.
9.  SuperAdmin operator approval and basic complaint oversight.
10. Role-based access control.

### Phase 2 --- Trust and Support (P1)

1.  Lost-and-found reports and operator review.
2.  Passenger complaints and operator responses.
3.  SuperAdmin complaint monitoring.
4.  Cancellation requests and policy display.
5.  Verified reviews and ratings.
6.  Basic dashboard analytics.
7.  Notifications for booking status changes.

### Phase 3 --- Advanced Features (P2)

1.  Live bus location sharing.
2.  Map-based trip tracking.
3.  More advanced analytics.
4.  SMS notifications.
5.  Online payments and refund integration.
6.  Offline-first enhancements and broader language support.

**Hackathon advice:** Build a complete end-to-end booking journey first.
A working search → seat → request → operator approval → ticket flow is
more convincing than many unfinished modules.

## 15. Acceptance Criteria

The MVP is ready for demonstration when:

-   A passenger can register/login.
-   A passenger can search and view seeded bus schedules.
-   A passenger can select an available seat and submit a booking
    request.
-   The request appears in the correct operator dashboard.
-   The operator can approve or reject the request.
-   An approved booking produces a valid digital ticket with a unique
    reference/QR.
-   A rejected or expired request releases its seat.
-   A passenger cannot see another passenger's private booking
    information.
-   An operator cannot modify another operator's buses or bookings.
-   SuperAdmin can approve an operator and monitor platform records.
-   Unauthorized users cannot access protected dashboards or APIs.
-   Lost-and-found and complaint workflows, if included in the demo,
    show clear statuses and responsible recipients.
-   The app clearly labels sample/demo data and does not claim fake
    real-time GPS or payment processing.

## 16. Demo Data and Demo Safety

For the hackathon, use clearly labelled sample data. Example:

-   Mountain Express --- Dhading to Kathmandu.
-   Green Valley --- Dhading to Kathmandu.
-   Sunrise Bus --- Kathmandu to Gorkha.

These are illustrative demo records only unless independently verified
with real operators. Do not present sample fares, schedules, seat
counts, operator approvals, or GPS coordinates as live real-world
information.

## 17. Risks and Mitigations

  -----------------------------------------------------------------------
  Risk                                Mitigation
  ----------------------------------- -----------------------------------
  Double booking                      Atomic backend reservation and
                                      database uniqueness/locking rules.

  Fake operators or buses             Admin verification before public
                                      listing.

  Stale bus location                  Show last-updated time and tracking
                                      status.

  Misrouted complaints                Clearly distinguish operator
                                      complaints from authority reports.

  Lost-item fraud                     Require identifying details and
                                      operator verification before
                                      return.

  Abusive reviews                     Verified-booking reviews and
                                      moderation/reporting.

  Scope too large                     Deliver Phase 1 before adding P1/P2
                                      modules.

  Weak network                        Cache public information where
                                      practical and show stale/offline
                                      state.

  Data leakage                        RLS, server-side authorization,
                                      minimal data exposure.
  -----------------------------------------------------------------------

## 18. Success Metrics

For a pilot or later release, measure:

-   Number of verified operators onboarded.
-   Number of active buses and schedules.
-   Number of passenger searches.
-   Search-to-booking-request conversion rate.
-   Booking approval/rejection rate.
-   Number of successfully completed bookings.
-   Average time for an operator to respond to a booking.
-   Lost-and-found resolution rate.
-   Complaint response and resolution time.
-   Percentage of active trips with functioning location updates.
-   Passenger satisfaction rating.

Do not invent baseline values or claim success metrics until the
platform has real usage data.

## 19. Future Roadmap

Potential future enhancements:

-   Online payment integration with supported Nepal payment providers.
-   SMS notifications for passengers with limited internet access.
-   Driver/conductor-specific account and trip workflow.
-   GPS device integration for more reliable bus tracking.
-   Route demand and occupancy analytics for operators.
-   Multi-language support.
-   Assisted booking through local counters.
-   Refund automation.
-   Emergency contact and verified authority escalation workflows.
-   Offline-friendly Progressive Web App (PWA).

## 20. Open Product Decisions

These decisions should be confirmed before production development:

1.  **Booking model:** Is a booking request always operator-approved, or
    can selected operators enable instant confirmation?
2.  **Seat hold duration:** How long should a pending request reserve a
    seat?
3.  **Payment:** Is payment offline at the counter/on the bus for MVP,
    or will online payment be integrated?
4.  **Cancellation:** Who approves cancellation and what are the refund
    rules?
5.  **Traffic Police complaints:** Is there an official partner/contact
    or integration? If not, the product must not claim official
    delivery.
6.  **Live location:** Who shares location---the operator's device, an
    authorized driver/staff account, or a GPS device?
7.  **Operator structure:** Can one transport company have multiple
    staff accounts?
8.  **Lost-and-found privacy:** What information is public, and what is
    shared only with the operator?
9.  **Languages:** Is Nepali the default, with English as an option?
10. **Verification:** Which documents or checks are required to approve
    an operator and bus?

## 21. Final Product Recommendation

GaunGadi should be positioned as a **rural-friendly transport
information, booking, and passenger-support platform**, not merely a
bus-ticket website.

Its strongest product story is:

-   **Find a bus:** Search reliable route, schedule, fare, and seat
    information.
-   **Book with clarity:** Submit a request and track whether it is
    pending or approved.
-   **Travel with confidence:** Access a digital ticket and, where
    available, live bus location.
-   **Get support:** Report lost items, submit complaints, and review
    completed journeys.
-   **Manage transport better:** Give operators a practical dashboard
    and SuperAdmins oversight.

The recommended launch sequence is to make booking and operator
management dependable first, then add lost-and-found, complaints,
reviews, and finally live tracking. This keeps the product ambitious
while ensuring the first release is demonstrably functional.
