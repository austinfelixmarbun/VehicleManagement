# Niko Mining - Vehicle Booking & Monitoring System

A responsive web application designed for a nickel mining company to manage fleet bookings, monitor fuel logs, schedule servicing, and enforce a multi-level approval process.

---

## Tech Stack & Versions

- PHP Version: PHP 8.3+ (Tested on 8.3.11)
- Database Version: MySQL 8.0+ (Tested on 8.0.46)
- Framework / Layout: Native PHP styled with the SB Admin 2 template (Bootstrap 4, jQuery, Chart.js, FontAwesome)

---

## Seeded User Accounts

The database contains the following pre-seeded test accounts:

| Username      | Password    | Full Name          | Role     | Level / Designation      |
| :------------ | :---------- | :----------------- | :------- | :----------------------- |
| admin         | admin123    | Administrator Pool | admin    | Fleet & Booking Creator  |
| approver1     | approver123 | John Doe           | approver | Level 1 Supervisor       |
| approver2     | approver123 | Jane Smith         | approver | Level 2 Manager          |
| approver_spv2 | approver123 | David Lee          | approver | Level 1 Supervisor (Alt) |
| approver_mgr2 | approver123 | Sarah Connor       | approver | Level 2 Manager (Alt)    |

Note: New accounts can be created using the "Create an Account" link on the login page.

---

## Installation and Execution Guide

### 1. Open the Project Folder

Open VS Code, select File -> Open Folder... and select this project directory:
`C:\Users\Austin\SWE\VehicleManagement`

### 2. Configure MySQL

The database connection in `db.php` is configured to connect to MySQL with:

- Host: 127.0.0.1
- Username: root
- Password: (empty)

On first execution, the system automatically creates the database `vehicle_management`, generates the tables, and seeds the sample data.

### 3. Start the Web Server

Open the VS Code Terminal and start PHP's built-in web server using the custom `php.ini` file (which enables the MySQL and SQLite extensions):

```bash
php -c php.ini -S localhost:8000
```

### 4. Access the Application

Open your web browser and go to:
[http://localhost:8000](http://localhost:8000)

---

## Physical Data Model (Database Schema)

```mermaid
erDiagram
    users ||--o{ bookings : "creates/approves"
    regions ||--o{ vehicles : "contains"
    vehicles ||--o{ bookings : "assigned"
    drivers ||--o{ bookings : "assigned"
    bookings ||--o{ fuel_logs : "has"
    vehicles ||--o{ service_schedules : "has"
    users ||--o{ app_logs : "triggers"

    users {
        int id PK
        string username
        string password
        string name
        string role "admin or approver"
        int approval_level "1 or 2"
    }

    regions {
        int id PK
        string name
    }

    vehicles {
        int id PK
        string name
        string plate_number
        string type "passenger or cargo"
        string ownership "owned or rented"
        string rental_company
        float fuel_consumption_rate
        string status "available, in_use, maintenance"
        int region_id FK
    }

    drivers {
        int id PK
        string name
        string phone
        string status "available, active, inactive"
    }

    bookings {
        int id PK
        int vehicle_id FK
        int driver_id FK
        int admin_id FK
        int approver_1_id FK
        int approver_2_id FK
        date start_date
        date end_date
        text purpose
        string status_1 "pending, approved, rejected"
        string status_2 "pending, approved, rejected"
        string status "pending, approved, rejected"
        datetime approved_date_1
        datetime approved_date_2
        datetime created_at
    }

    fuel_logs {
        int id PK
        int booking_id FK
        int vehicle_id FK
        date log_date
        float fuel_amount
        decimal cost
        int odometer
    }

    service_schedules {
        int id PK
        int vehicle_id FK
        date service_date
        text description
        decimal cost
        string status "scheduled, completed"
    }

    app_logs {
        int id PK
        int user_id FK
        string action
        text details
        datetime created_at
    }
```

---

## Booking & Approval Activity Flow

```mermaid
sequenceDiagram
    autonumber
    actor Admin
    actor Approver1 as Level 1 Supervisor
    actor Approver2 as Level 2 Manager
    participant System as App System
    participant DB as MySQL Database

    Admin->>System: Input Booking (select vehicle, driver, Approver 1, Approver 2)
    System->>DB: Save Booking with status = pending
    System->>DB: Log Action "Booking Created"
    Note over Approver1: Supervisor sees pending booking in Approvals Panel
    Approver1->>System: Approve or Reject
    alt Supervisor Rejects
        System->>DB: Set status_1 = rejected, status = rejected
        System->>DB: Log Action "Booking Rejected by Supervisor"
    else Supervisor Approves
        System->>DB: Set status_1 = approved
        System->>DB: Log Action "Booking Approved by Supervisor"
        Note over Approver2: Manager now sees booking in Approvals Panel
        Approver2->>System: Approve or Reject
        alt Manager Rejects
            System->>DB: Set status_2 = rejected, status = rejected
            System->>DB: Log Action "Booking Rejected by Manager"
        else Manager Approves
            System->>DB: Set status_2 = approved, status = approved
            System->>DB: Log Action "Booking Approved by Manager"
            System->>DB: Set vehicle status = 'in_use', driver status = 'active'
        end
    end
```

---

## Activity Logging

The application logs actions performed by users to ensure transparency and accountability. Logs can be inspected in:

- Dashboard: Recent system activities are listed at the bottom of the index page.
- System Logs: Dedicated interface (Admin only) with search and filter capabilities.
