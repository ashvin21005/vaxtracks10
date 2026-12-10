# VaxTrack System Flowchart

These diagrams show the system architecture and data flow, followed by the main user journeys and operational workflows.

## System architecture and data flow

```mermaid
flowchart LR
    BHW[BHW] --> Browser[Web browser]
    CHO[CHO administrator] --> Browser
    Browser --> WebRoutes[Laravel web routes]
    WebRoutes --> WebGuard[Session authentication<br/>password-change and role checks]
    WebGuard --> WebControllers[Web controllers]
    WebControllers --> Services[Shared application services]
    WebControllers --> Blade[Blade pages and CSV exports]
    Blade --> Browser

    Client[API client] --> Token[POST /api/v1/tokens]
    Token --> TokenAuth[Sanctum token]
    Client --> ApiRoutes[REST API /api/v1]
    TokenAuth -. bearer token .-> ApiRoutes
    ApiRoutes --> ApiGuard[Sanctum authentication<br/>active-account and role checks]
    ApiGuard --> ApiControllers[API controllers]
    ApiControllers --> Services
    ApiControllers --> Json[JSON responses]
    Json --> Client

    Services --> DB[(MySQL / MariaDB<br/>application data)]
    Services --> Cache[(Forecast cache)]

    subgraph CoreFlows[Core data workflows]
        Registration[Register child and guardian] --> EPI[Generate or update EPI schedule]
        EPI --> Schedules[(Vaccination schedules)]
        EPI --> Reminders[(Pending SMS reminders)]
        Dose[Record administered dose] --> Validation[Validate age, dose and interval]
        Validation --> Records[(Immunization records)]
        Validation --> FEFO[Deduct earliest-expiring stock]
        FEFO --> Stock[(Station inventory, batches<br/>and movement ledger)]
        Stock --> Thresholds[Calculate stock status<br/>and reorder thresholds]
        Thresholds --> Dashboard[CHO and BHW dashboards]
    end
    Services --> Registration
    Services --> Dose
    Schedules --> Services
    Reminders --> Services
    Records --> Services
    Stock --> Services

    Cron[System cron<br/>runs artisan schedule:run] --> Scheduler[Laravel scheduler]
    Scheduler --> SmsJob[Daily sms:send-due<br/>08:00 Asia/Manila]
    SmsJob --> Reminders
    SmsJob --> SmsGate{Live SMS enabled<br/>and daily limit available?}
    SmsGate -- No --> Simulate[Mark as simulated or failed]
    SmsGate -- Yes --> SkySMS[SkySMS gateway]
    SkySMS --> SmsStatus[Save delivery status]
    Simulate --> SmsStatus
    SmsStatus --> DB

    Scheduler --> ForecastJob[Weekly forecast:generate<br/>Monday 02:00]
    ChoRefresh[CHO manual refresh] --> ForecastJob
    ForecastJob --> History[Build station/vaccine history<br/>from valid immunizations and stock data]
    History --> Python[Python forecasting script]
    Python --> PythonOK{Forecast result valid?}
    PythonOK -- Yes --> Forecast[Forecast results]
    PythonOK -- No --> Fallback[PHP moving-average fallback]
    Forecast --> Cache
    Fallback --> Cache
    Cache --> Thresholds
    Cache --> Dashboard
```

## User journeys and operational workflows

```mermaid
flowchart TD
    Start([Open VaxTrack]) --> Login[Sign in]
    Login --> Valid{Credentials valid?}
    Valid -- No --> Login
    Valid -- Yes --> Password{Password change required?}
    Password -- Yes --> ChangePassword[Change password]
    Password -- No --> Role{Account role?}
    ChangePassword --> Role

    Role -- BHW --> BHWHome[BHW dashboard<br/>assigned health station]
    Role -- CHO Administrator --> CHOHome[CHO dashboard<br/>city-wide view]

    subgraph BHWWork[BHW workflow]
        BHWHome --> BHWChoice{Choose a task}
        BHWChoice -- Register child --> Child[Register child and guardian]
        Child --> CreateSchedule[Create EPI vaccination schedule]
        BHWChoice -- Review schedule --> Schedule[Review pending, due,<br/>and overdue doses]
        CreateSchedule --> Schedule
        Schedule --> Due{Dose administered?}
        Due -- No --> ReminderProcess[Keep schedule pending<br/>and process reminders]
        Due -- Yes --> RecordDose[Record vaccination dose]
        BHWChoice -- Add past dose --> Historical[Record historical immunization]
        BHWChoice -- View reminders --> SMSMonitoring[Review SMS monitoring]
    end

    RecordDose --> SaveRecord[Save immunization record<br/>and update schedule]
    SaveRecord --> DeductStock[Deduct stock using FEFO<br/>earliest expiry first]
    DeductStock --> Ledger[Log inventory movement]
    Ledger --> BHWHome
    Historical --> BHWHome
    ReminderProcess --> SMSMonitoring
    SMSMonitoring --> BHWHome

    subgraph CHOWork[CHO Administrator workflow]
        CHOHome --> CHOChoice{Choose a task}
        CHOChoice -- Manage stations and BHWs --> Users[Manage health stations<br/>and BHW accounts]
        CHOChoice -- Manage vaccines --> Vaccines[Manage vaccine catalogue]
        CHOChoice -- Manage stock --> Inventory[Receive or adjust inventory]
        CHOChoice -- View forecasts --> ForecastView[Review or export demand forecast]
        CHOChoice -- Configure SMS --> Settings[Configure SMS controls<br/>and daily limit]
        CHOChoice -- Review city status --> Reports[Review KPIs and stock alerts]
        Users --> CHOHome
        Vaccines --> CHOHome
        Inventory --> CHOHome
        ForecastView --> CHOHome
        Settings --> CHOHome
        Reports --> CHOHome
    end

    Inventory --> Ledger

    subgraph SMSFlow[Automated SMS reminder process]
        Schedule --> Queue[Create reminder entries<br/>for scheduled doses]
        Queue --> Daily[Daily scheduler<br/>08:00 Asia/Manila]
        Daily --> IsDue{Reminder stage due today?}
        IsDue -- No --> Wait[Wait until its reminder date]
        Wait --> Daily
        IsDue -- Yes --> SMSControl{Live API enabled<br/>and daily limit available?}
        SMSControl -- Yes --> Simulation{Simulation mode?}
        SMSControl -- No --> Simulation
        Simulation -- No --> Send[Send through SkySMS]
        Simulation -- Yes --> Simulate[Mark sent without<br/>calling SkySMS]
        Send --> Delivery[Save delivery status]
        Simulate --> Delivery
        Delivery --> SMSMonitoring
    end

    subgraph ForecastFlow[Demand forecast process]
        Ledger --> ForecastInput[Use immunization and<br/>inventory history]
        ForecastInput --> ForecastRun[Weekly scheduled run<br/>or CHO refresh]
        ForecastRun --> PythonAvailable{Python engine available?}
        PythonAvailable -- Yes --> PythonForecast[Generate forecast with<br/>Python engine]
        PythonAvailable -- No --> PHPForecast[Use PHP moving-average fallback]
        PythonForecast --> Reorder[Calculate forecast-based<br/>reorder levels]
        PHPForecast --> Reorder
        Reorder --> StockStatus{Stock below reorder level?}
        StockStatus -- Yes --> Alert[Show low-stock alert]
        StockStatus -- No --> Normal[Show current stock status]
        Alert --> CHOHome
        Normal --> CHOHome
    end
```
