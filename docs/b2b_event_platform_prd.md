# Product Requirements Document — B2B Event Platform

**Version:** 0.1  
**Status:** Draft  
**Document type:** Product Requirements Document (PRD)

This document defines the product goals, user roles, functional requirements, business rules, user journeys, and acceptance criteria independently of the implementation technology. It is intended to serve as the basis for development epics, user stories, and tickets.

## 1. Product Overview

### 1.1. Product Description

The B2B Event Platform is a web application for a business association that organizes various business events throughout the year, including trade fairs, conferences, business forums, and networking events.

The platform digitizes event organization, company registration, event participation, and business meeting scheduling between companies.

The application consists of three main areas:

- A public website presenting the association.
- A company portal for registered companies.
- An administration portal for managing the platform.

### 1.2. Problem Statement

Organizing business events often requires manually collecting registrations, communicating by email, maintaining participant records, and coordinating business meeting schedules.

The platform should centralize these processes and allow companies to independently participate in events and establish business connections.

### 1.3. Product Goals

- Digitize company registration and event registration.
- Reduce the administrative workload of event organizers.
- Facilitate business networking between companies.
- Prevent overlapping B2B meeting bookings.
- Maintain centralized records of events, companies, and registrations.
- Ensure controlled access to business information.
- Support multiple types of events throughout the year on a single platform.

## 2. User Roles and Permissions

The system has two authenticated user roles. A public visitor is an unauthenticated user, not an additional authenticated role.

| Role | Description |
|---|---|
| Public visitor | Views public association content and accesses registration and login. |
| Registered company | Manages its own company profile, registers for events, views participants, and schedules B2B meetings. |
| Administrator | Manages events, accesses the complete company database, configures meeting slots, and oversees registrations. |

### 2.1. Permission Matrix

| Functionality | Public visitor | Company | Administrator |
|---|:---:|:---:|:---:|
| View landing page | Yes | Yes | Yes |
| Register a company | Yes | No | No |
| Edit own company profile | No | Yes | Yes* |
| View upcoming events | No | Yes | Yes |
| Register for an event | No | Yes | No |
| View event participants | No | Conditional | Yes |
| Send B2B invitations | No | Conditional | No |
| Accept or decline invitations | No | Yes | No |
| View own meetings | No | Yes | No |
| Create events | No | No | Yes |
| Edit events | No | No | Yes |
| Delete events | No | No | Yes |
| Configure meeting slots | No | No | Yes |
| View complete company database | No | No | Yes |
| View all event registrations | No | No | Yes |

**Conditional:** A company must have an active registration for the relevant event to access its participant list and meeting functionality. Participant-list eligibility is a proposed privacy rule pending confirmation in Section 12.

\* Administrator access to company profile editing should be clarified; administrators do not need their own company profile.

Authorization must be enforced on the backend, not merely by hiding UI controls.

## 3. Application Structure

```text
B2B Event Platform
├── Public website
│   ├── Landing page
│   ├── About us
│   ├── Gallery
│   ├── Contact
│   ├── Login
│   └── Registration
├── Company portal
│   ├── Events (default after login)
│   ├── Company profile
│   ├── My registrations
│   └── B2B meetings
└── Administration portal
    ├── Dashboard
    ├── Manage events
    ├── Manage companies
    ├── Registrations
    ├── Meeting slots
    └── Event meetings
```

## 4. Functional Requirements

### 4.1. Landing Page

The public website presents the association and directs companies toward platform registration.

| ID | Requirement |
|---|---|
| LP-01 | Display basic information about the association. |
| LP-02 | Present the association's activities in the About section. |
| LP-03 | Display a photo gallery of previous activities. |
| LP-04 | Present the types of events organized by the association. |
| LP-05 | Display contact information. |
| LP-06 | Provide a company registration call to action. |
| LP-07 | Provide a login option for existing users. |
| LP-08 | Provide a responsive design for mobile and desktop devices. |

### 4.2. Authentication and Company Registration

Individuals cannot register as independent participants. Every registered company user must be associated with a company.

#### Proposed Registration Form

| Field | Required |
|---|:---:|
| Company name | Yes |
| Company ID / tax identification number | Yes |
| Industry | Yes |
| Country | Yes |
| City | Yes |
| Company website | No |
| Company description | No |
| Representative first name | Yes |
| Representative last name | Yes |
| Business email | Yes |
| Phone number | Yes |
| Password | Yes |
| Confirm password | Yes |
| Acceptance of terms and privacy policy | Yes |

| ID | Requirement |
|---|---|
| AUTH-01 | Registration must include company information. |
| AUTH-02 | Create a company profile during registration. |
| AUTH-03 | Support login using email and password. |
| AUTH-04 | Support logout. |
| AUTH-05 | Support password reset. |
| AUTH-06 | Validate submitted information. |
| AUTH-07 | Assign the company role to newly registered users. |
| AUTH-08 | Prevent duplicate company registrations. |
| AUTH-09 | Verify the user's email address. |
| AUTH-10 | Require administrator approval after email verification before a company can log in. |

Product decision confirmed December 13, 2026: email verification is followed by administrator approval for every new company and existing unactivated company account. Existing active companies retain access. Rejected applications remain blocked and can be reopened by an administrator; a rejection reason is required and emailed to the company.

### 4.3. Company Profile Management

Each company has its own profile, which it can edit after registration.

| ID | Requirement |
|---|---|
| CMP-01 | View own company profile. |
| CMP-02 | Edit basic company information. |
| CMP-03 | Upload company logo. |
| CMP-04 | Add a company description. |
| CMP-05 | Add a textual description of products and services. |
| CMP-06 | Select industry and business activities. |
| CMP-07 | Edit contact information. |
| CMP-08 | View profiles of other participants in a shared event. |

Company profile information must be separated from account information. Passwords and private account information must never be exposed to other companies.

### 4.4. Event Management

Only administrators may create, edit, publish, cancel, or delete events.

#### Event Business Data

| Field | Required |
|---|:---:|
| Event name | Yes |
| Event type | Yes |
| Short description | Yes |
| Detailed description | Yes |
| Start date and time | Yes |
| End date and time | Yes |
| Location | Conditional |
| Format (in-person, online, hybrid) | Yes |
| Cover image | No |
| Registration deadline | Yes |
| Maximum number of participating companies | No |
| In-person B2B meetings enabled | Yes |
| Online B2B meetings enabled | Yes |
| In-person meeting slots | Conditional |
| Event status | Yes |

Suggested event types: trade fair, conference, business forum, workshop, networking event, and other.

Event types should be treated as categories rather than separate entities requiring different implementations. All event types can share the same registration and B2B meeting systems.

#### Event Lifecycle

```mermaid
stateDiagram-v2
    [*] --> Draft
    Draft --> Published
    Published --> InProgress
    InProgress --> Completed
    Published --> Cancelled
    InProgress --> Cancelled
    Completed --> [*]
    Cancelled --> [*]
```

| Status | Description |
|---|---|
| Draft | Created but not visible to companies. |
| Published | Visible to registered companies. |
| In progress | Event is currently taking place. |
| Completed | Event has ended. |
| Cancelled | Event has been cancelled. |

| ID | Requirement |
|---|---|
| EVT-01 | Create a new event. |
| EVT-02 | Edit an existing event. |
| EVT-03 | Delete an event. |
| EVT-04 | Publish an event. |
| EVT-05 | Save an event as a draft. |
| EVT-06 | Configure a registration deadline. |
| EVT-07 | Configure event capacity. |
| EVT-08 | Configure B2B meeting options. |
| EVT-09 | View registered companies. |
| EVT-10 | Cancel an event. |
| EVT-11 | View past events. |
| EVT-12 | View all scheduled meetings for an event. |

**Recommendation:** Permanent deletion should only be permitted for events without registrations or meetings. Events with existing registrations should be cancelled or archived to preserve business records.

### 4.5. Event Discovery and Registration

Registered users can view upcoming published events and register their own companies.

#### Illustrative Event Listing

| Event | Type | Date | Location | Available action |
|---|---|---|---|---|
| International Business Expo | Trade fair | June 22–24, 2027 | Sarajevo | View details / Register |
| Wood Industry Conference | Conference | March 18, 2027 | Sarajevo | View details / Participants |
| Business Networking Forum | Business forum | January 29, 2027 | Žepče | View details / Register |

These are illustrative UI data, not verified event listings.

| ID | Requirement |
|---|---|
| REG-01 | View upcoming published events. |
| REG-02 | Filter events by type and date. |
| REG-03 | View individual event details. |
| REG-04 | Register a company for an event. |
| REG-05 | Prevent duplicate registrations. |
| REG-06 | View own event registrations. |
| REG-07 | Cancel own registration. |
| REG-08 | View companies registered for the same event. |
| REG-09 | Search participants by company name and industry. |
| REG-10 | Validate the registration deadline and available capacity. |

#### Business Rules

- Registration occurs at the company level, not the individual level.
- A company may participate in multiple events simultaneously.
- A company may have only one active registration per event.
- Following successful registration, a company gains access to the event participant list and B2B meeting functionality under the proposed access policy.

## 5. B2B Meeting Management

This is the core business functionality and likely the most complex module of the platform.

### 5.1. Meeting Types

| Property | In-person meeting | Online meeting |
|---|---|---|
| Duration | 30 minutes | 30 minutes |
| Scheduling | Administrator-defined event slots | Freely selected future time |
| Location | Designated B2B meeting area at the event | Online meeting link |

Both companies must have an active registration for the same event through which the meeting is scheduled.

### 5.2. In-person Time Slot Configuration

When creating or editing an event, administrators define the time intervals during which in-person meetings can take place. The system automatically divides these intervals into 30-minute slots.

**Example: June 22, 2027 — Day 1**

Configured intervals: 09:00–12:00 and 14:00–16:00.

| Morning slots | Afternoon slots |
|---|---|
| 09:00–09:30 | 14:00–14:30 |
| 09:30–10:00 | 14:30–15:00 |
| 10:00–10:30 | 15:00–15:30 |
| 10:30–11:00 | 15:30–16:00 |
| 11:00–11:30 | |
| 11:30–12:00 | |

The administrator must be able to define multiple intervals per day and different intervals for each day of a multi-day event. End times must be later than start times. Only complete 30-minute slots are generated.

A slot does not necessarily represent a single meeting across the entire event. Multiple pairs of companies may hold meetings simultaneously, provided that no company is double-booked and sufficient physical capacity is available.

### 5.3. Meeting Scheduling Flow

```mermaid
flowchart TD
    A[Company opens event] --> B[View registered companies]
    B --> C[Select target company]
    C --> D{Meeting type}
    D -->|In-person| E[Select administrator-defined slot]
    D -->|Online| F[Select available date and time]
    E --> G[Check availability of both companies]
    F --> G
    G --> H[Send invitation]
    H --> I[Pending]
    I --> J{Recipient response}
    J -->|Accept| K[Recheck availability and confirm meeting]
    J -->|Decline| L[Decline invitation]
```

### 5.4. Meeting Request

A meeting request contains:

- Sending company.
- Receiving company.
- Associated event.
- Meeting type.
- Meeting date, start time, and end time.
- Optional message.
- Meeting status.

#### Illustrative Meeting Request Form

| Field | Behavior |
|---|---|
| Target company | Selected from eligible event participants. |
| Associated event | Current event. |
| Meeting type | In-person or online. |
| Date | Event date for in-person meetings; preferred future date for online meetings, subject to final product decision. |
| Time | Available administrator-defined slot or freely selected online time. |
| Duration | Fixed at 30 minutes. |
| Message | Optional. |
| Initial status | Pending. |

Example: Company ABC d.o.o., International Business Expo, June 22, 2027, 10:00–10:30, in-person meeting.

### 5.5. Meeting Statuses

| Status | Meaning |
|---|---|
| Pending | Invitation sent; awaiting a response. |
| Accepted | Invitation accepted and meeting confirmed. |
| Declined | Invitation declined. |
| Cancelled | Meeting or request cancelled. |
| Expired | Proposed meeting time passed without a response. |
| Completed | Scheduled end time of a confirmed meeting has passed; this does not prove attendance. |

### 5.6. Meeting Business Rules

| ID | Business rule |
|---|---|
| BR-M01 | Every meeting lasts 30 minutes. |
| BR-M02 | Both companies must be registered for the same event. |
| BR-M03 | A company cannot schedule a meeting with itself. |
| BR-M04 | An in-person meeting must use a slot configured for the relevant event. |
| BR-M05 | An online meeting is independent of administrator-defined meeting slots. |
| BR-M06 | Meetings cannot be scheduled in the past. |
| BR-M07 | A company cannot have two confirmed meetings that overlap in time. |
| BR-M08 | Only the recipient can accept or decline an invitation. |
| BR-M09 | The system must recheck both companies' availability when an invitation is accepted. |
| BR-M10 | Either participating company may cancel a confirmed meeting. |
| BR-M11 | Cancelling a meeting releases its reserved time. |
| BR-M12 | Cancelling an event registration cancels related future meetings and invitations. |
| BR-M13 | Conflict detection must cover all events and both meeting types. |

#### Open Decision: Does a Pending Invitation Reserve a Time Slot?

| Soft reservation | Hard reservation |
|---|---|
| Pending invitations do not reserve the slot exclusively. | Pending invitations immediately reserve the slot. |
| Multiple invitations may be pending for the same time. | Only one active reservation per company and time is allowed. |
| Availability is checked again upon acceptance. | The reservation is released upon rejection or expiration. |
| Greater flexibility. | Simpler user experience, but may block schedules unnecessarily. |

**Recommendation:** Use soft reservations. The first accepted invitation reserves the time for the participating companies, and conflicting pending invitations can no longer be accepted. This prevents unresponsive companies from unnecessarily blocking other companies' schedules.

### 5.7. My Meetings

Companies have a centralized view of their meetings across all events.

Suggested UI tabs:

- **Incoming:** Received invitations, with Accept and Decline actions for pending requests.
- **Sent:** Sent invitations and their current statuses.
- **Confirmed:** Accepted meetings, including event, date, time, and meeting type.

| ID | Requirement |
|---|---|
| MTG-01 | Send an in-person meeting invitation. |
| MTG-02 | Send an online meeting invitation. |
| MTG-03 | View received invitations. |
| MTG-04 | View sent invitations. |
| MTG-05 | Accept an invitation. |
| MTG-06 | Decline an invitation. |
| MTG-07 | Withdraw a sent invitation. |
| MTG-08 | Cancel a confirmed meeting. |
| MTG-09 | View confirmed meetings. |
| MTG-10 | Detect scheduling conflicts. |
| MTG-11 | View meetings in a calendar format. |
| MTG-12 | Add a link for an online meeting. |
| MTG-13 | View past meeting history. |

## 6. Administration Portal

### 6.1. Administrator Dashboard

All platform administration is inside WordPress Admin under EventExpo (December 17, 2026 decision). Overview remains the administrator landing screen. The frontend application is for company workflows; administrators may preview event pages.

Events, Companies, Landing page, Industries and Event Types share this menu. Each event links to its registrations and meetings. Current company registrations remain automatically confirmed; historical attendee registrations and their field builder use separate tabs. Retired frontend management URLs redirect administrators to WP Admin and cannot accept writes.

The WP Admin overview provides key platform metrics.

| Metric | Illustrative value |
|---|---:|
| Registered companies | 248 |
| Upcoming events | 6 |
| Event registrations | 184 |
| Confirmed B2B meetings | 92 |

Suggested visualizations include registrations by event and meeting counts grouped by status.

| Event | Illustrative registrations |
|---|---:|
| Expo | 84 |
| Conference | 52 |
| Forum | 31 |
| Workshop | 17 |

| Meeting status | Illustrative count |
|---|---:|
| Accepted | 92 |
| Pending | 32 |
| Declined | 14 |
| Cancelled | 6 |

All dashboard values are illustrative.

### 6.2. Company Management

The complete company database is accessible exclusively to administrators.

| ID | Requirement |
|---|---|
| ADM-01 | View all registered companies. |
| ADM-02 | Search companies by name. |
| ADM-03 | Filter by industry, country, and account status. |
| ADM-04 | View individual company details. |
| ADM-05 | View events in which a company participates. |
| ADM-06 | Deactivate and reactivate company accounts. |
| ADM-07 | View company registration date. |
| ADM-08 | Export the company list to CSV. |

### 6.3. Event Administration

Within each event, administrators can access basic information, registered companies, registration statistics, meeting slot configuration, B2B meeting lists, and invitation statuses.

Exporting event participants and meeting schedules to CSV or Excel is recommended to support operational preparation for trade fairs and conferences.

## 7. Email Notifications

Company communication uses email. In-app notifications were removed by product decision on December 16, 2026.

| Trigger | Recipient | Channel |
|---|---|---|
| Successful account registration | Registered company | Email |
| Successful event registration | Registered company | Email |
| New B2B invitation | Recipient | Email |
| Invitation accepted | Sender | Email |
| Invitation declined | Sender | Meeting status in My meetings; no email |
| Meeting cancelled | Other company | Email |
| Upcoming meeting | Both companies | Email |
| Event changed or cancelled | Registered companies | Email |

Emails link directly to the relevant event or meeting. There is no notification inbox, bell or read/unread state.

## 8. Conceptual Data Model

This section describes business entities and their relationships, not a finalized database implementation.

```mermaid
erDiagram
    COMPANY o|--o{ USER : has
    COMPANY ||--o{ EVENT_REGISTRATION : submits
    EVENT ||--o{ EVENT_REGISTRATION : receives
    EVENT ||--o{ MEETING_SLOT : defines
    EVENT ||--o{ MEETING : contains
    MEETING_SLOT o|--o{ MEETING : assigned_to
    COMPANY ||--o{ MEETING : sends
    COMPANY ||--o{ MEETING : receives
```

| Entity | Responsibility | Illustrative attributes |
|---|---|---|
| User | Authentication, role, and account | id, email, role, company_id |
| Company | Business profile | id, name, industry, contact_info |
| Event | Event information and configuration | id, name, type, start_time, end_time, status |
| EventRegistration | Relationship between company and event | id, event_id, company_id, status, registered_at |
| MeetingSlot | Allowed in-person meeting times | id, event_id, start_time, end_time, capacity (optional) |
| Meeting | Invitation and meeting lifecycle | id, event_id, sender_company_id, receiver_company_id, slot_id (nullable), start_time, end_time, type, status |

The `User` entity should remain separate from `Company`, even if the MVP allows only one account per company. This preserves the option to support multiple employees in the future. Administrator accounts do not require a company association.

A separate `MeetingInvitation` entity is unnecessary for the proposed model: a meeting with status `Pending` represents the invitation.

## 9. Security and Non-functional Requirements

| ID | Requirement |
|---|---|
| NFR-01 | Role-based access control. |
| NFR-02 | Ownership checks for every private resource. |
| NFR-03 | Protection against unauthorized access to other companies' data. |
| NFR-04 | Secure password hashing. |
| NFR-05 | HTTPS communication. |
| NFR-06 | Validation of all user input. |
| NFR-07 | Protection against double-booking caused by concurrent requests. |
| NFR-08 | Responsive user interface. |
| NFR-09 | Regular database backups. |
| NFR-10 | Audit logging of administrative activities. |
| NFR-11 | Pagination of event and company lists. |
| NFR-12 | Error logging and monitoring. |
| NFR-13 | Correct time zone handling. |
| NFR-14 | Personal data protection and privacy policy. |

### 9.1. Data Visibility

| Data | Authorized audience |
|---|---|
| Public association content | Everyone |
| Published events | Registered companies and administrators |
| Unpublished events | Administrators only |
| Own company profile | Owner and administrator |
| Other companies' business profiles | Participants of a shared event and administrators |
| Private user account information | Account owner and authorized administrators, where necessary; never passwords |
| Complete company database | Administrators only |
| Individual B2B meeting | Two participating companies and administrators |
| Complete event meeting schedule | Administrators only |

Companies must not be able to access unauthorized information by manipulating URLs or resource identifiers, or by directly calling API endpoints.

## 10. User Stories and Acceptance Criteria

The following checklist covers the most important user stories and critical functionality. Checkboxes are initially unchecked; they do not indicate implementation status.

### US-01 — Company Registration

As a company representative, I want to register my company so that I can participate in business events.

- [ ] Registration requires all mandatory company information.
- [ ] Successful registration creates a User and a Company.
- [ ] The user automatically receives the company role.
- [ ] Duplicate company accounts are prevented.

### US-02 — Event Registration

As a company representative, I want to register my company for an event so that we can participate and network with other companies.

- [ ] The user can view published events.
- [ ] The user can register only their own company.
- [ ] Duplicate registrations are prevented.
- [ ] After successful registration, the user gains access to the participant list under the proposed access policy.

### US-03 — Request an In-person Meeting

As a company representative, I want to request a meeting during an event so that I can meet a potential business partner in person.

- [ ] Both companies have active registrations for the event.
- [ ] Only valid administrator-defined slots can be selected.
- [ ] The system checks for scheduling conflicts.
- [ ] The created invitation has status `Pending`.

### US-04 — Request an Online Meeting

As a company representative, I want to request an online meeting so that I can connect with a business partner outside the in-person meeting schedule.

- [ ] The user can select a future time independent of administrator-defined event slots.
- [ ] The meeting duration is 30 minutes.
- [ ] The system checks for scheduling conflicts.

### US-05 — Respond to a Meeting Request

As a meeting invitation recipient, I want to accept or decline a request so that I can control my company's schedule.

- [ ] Only the recipient can accept or decline the invitation.
- [ ] Availability is rechecked upon acceptance.
- [ ] The meeting status is updated.
- [ ] The sender receives an acceptance email; declined invitations are visible in My meetings.

### US-06 — Administrator Event Management

As an administrator, I want to manage events so that companies can participate in association activities.

- [ ] Only administrators can create and edit events.
- [ ] Draft events are not visible to companies.
- [ ] Administrators can configure B2B meeting slots.
- [ ] Administrators can view all registrations.

### US-07 — Restricted Data Access

As a platform administrator, I want to restrict access to company and event data so that private information is protected.

- [ ] Companies cannot view the complete company database.
- [ ] Companies cannot create events.
- [ ] Companies cannot access other companies' private meetings.
- [ ] Direct unauthorized API requests are rejected.

## 11. MVP Scope and Development Roadmap

The proposed development sequence is organized into epics according to their dependencies.

| Epic | Name | Scope |
|---|---|---|
| 01 | Authentication and Authorization | Registration, login, logout, password reset, role management, resource protection. |
| 02 | Company Management | Company profiles, viewing and editing data, administrator company database. |
| 03 | Event Management | Administrator CRUD, event lifecycle, publishing, and event configuration. |
| 04 | Event Registration | Event discovery, registration, cancellation, and participant lists. |
| 05 | B2B Slot Management | Administrator-defined intervals, slot generation, and availability checks. |
| 06 | B2B Meeting Management | Invitations, acceptance, rejection, cancellation, and conflict prevention. |
| 07 | Email notifications | Registration, event and meeting emails and reminders. |
| 08 | Dashboards and Landing Page | Public website, Events as the company home page, administrator dashboard, and final UX. |
| 09 | Testing and Deployment | Integration, security and concurrency testing, and deployment. |

### 11.1. Out of Scope for MVP

| Functionality | Proposed future phase |
|---|---|
| Multiple user accounts per company | V2 |
| Google and Outlook calendar integrations | V2 |
| Automatic video meeting link generation | V2 |
| Direct company-to-company chat | V2 |
| Online event fee payments | V2 |
| Trade fair booth management | V2 |
| Different registration forms per event | V2 |
| AI-powered business partner recommendations | V3 |
| Event-independent B2B meetings (B2B 365) | V2 |
| Advanced analytics and reporting | V2 |
| Mobile application | V3 |

## 12. Open Product Decisions

The remaining business decisions were not explicitly finalized. Except for the company-account activation decision in §12.2, confirmed on December 13, 2026, checked options indicate recommendations rather than confirmed requirements. Review the remaining decisions before promoting the PRD to version 1.0.

### 12.1. How many user accounts can a company have?

- [x] One user account per company.
- [ ] Multiple employees of the same company may have accounts.

### 12.2. How is a company account activated?

- [ ] Automatically after email verification.
- [x] Email verification followed by administrator approval is required for every company account application.
- [ ] Automatically without verification.

### 12.3. Who can view companies registered for an event?

- [x] Only companies registered for that event (and administrators).
- [ ] All registered companies, regardless of event participation.

### 12.4. When can an online B2B meeting take place?

- [x] At any future time, independently of the event dates.
- [ ] Only during the event dates.
- [ ] During a separate period configured by an administrator.

### 12.5. How does a pending invitation affect availability?

- [x] It does not block the time until accepted (soft reservation).
- [ ] It blocks the time immediately until a response or expiration (hard reservation).

### 12.6. How is physical meeting capacity managed?

- [x] Administrator defines the maximum number of simultaneous meetings.
- [ ] Unlimited simultaneous meetings, subject to company availability.
- [ ] Administrator defines individual meeting tables.

### 12.7. How are online meetings organized?

- [x] One participating company manually adds a meeting link.
- [ ] Automatic integration with Zoom, Teams, or Google Meet.
- [ ] Companies arrange meeting links outside the platform.

### 12.8. Does event registration require approval?

- [x] Automatic confirmation if eligibility requirements are met.
- [ ] Administrator approves every registration.
- [ ] Administrator selects the approval method for each event.

### 12.9. Can administrators modify confirmed meetings?

- [x] Administrators can cancel meetings but cannot unilaterally change the time.
- [ ] Administrators can only view meetings.
- [ ] Administrators have full control over meetings.

### 12.10. Which languages should the platform support?

- [ ] Bosnian and English.
- [x] Bosnian and English. Bosnian Latin (ijekavian) is the default.
- German is deferred; see [language support](languages.md) for the extension requirements.
- [ ] Bosnian only.
- [ ] English only.

### 12.11. Do different event types require different registration forms?

- [x] All events use the same registration form for the MVP.
- [ ] Each event type has a separate form.
- [ ] Administrators dynamically configure form fields.

### 12.12. Can a company schedule multiple meetings with the same company?

- [x] Yes, provided that the meeting times do not overlap.
- [ ] Only one active meeting per pair of companies and event.

## 13. Recommended Next Steps

Finalize the open product decisions, resolve any resulting contradictions, and promote this document to version 1.0. Use the approved PRD to develop the following supporting documents.

| Document | Purpose |
|---|---|
| Product Requirements Document | Defines what the application should do and why. |
| Software Requirements Specification | Defines detailed system behavior and business rules. |
| System Design Document | Defines architecture, database design, and technical decisions. |
| API Specification | Defines endpoints, request/response models, and authorization. |
| UI/UX Specification | Defines screens, navigation, and user journeys. |
| Product Backlog | Defines epics, user stories, and development tasks. |
| Test Plan | Defines functional, security, and integration tests. |

## 14. Assumptions and Document Status

This PRD is technology-independent and can be used for either the existing WordPress implementation or a standalone application built with a different technology stack.

The core requirements are the association landing page, company-only registration, upcoming events, event participation, visibility of event participants, 30-minute B2B meetings, administrator-defined in-person slots, flexible online meeting scheduling, invitation acceptance and rejection, administrator event CRUD, and exclusive administrator access to the full company database.

Company-account email verification and administrator approval in §12.2 were confirmed on December 13, 2026. Other additional features such as registration cancellation, capacity limits, administrator meeting oversight, and the remaining options in Section 12 are proposed requirements rather than explicitly approved product decisions. They should be validated before implementation.
