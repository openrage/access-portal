.
├── bin
│   ├── cleanup-duplicate-jobcodes.php
│   ├── export-reports.php
│   ├── import-employees.php
│   ├── import-job-codes.php
│   ├── migrate.php
│   ├── purge-test-data.php
│   ├── reconcile.php
│   └── run-alerts.php
├── composer.json
├── composer.lock
├── config
│   ├── ad.php
│   ├── alerts.php
│   ├── compliance.php
│   ├── database.dev.php
│   ├── database.php
│   ├── debug.php
│   ├── email.php
│   └── session.php
├── CONTRIBUTING.md
├── cookies.txt
├── core
│   ├── ModuleEngine.php
│   ├── Module.php
│   ├── ModuleRegistry.php
│   └── README.md
├── docs
│   ├── ai-prompt-guide.md
│   ├── architecture.md
│   ├── architecture.pdf
│   ├── CONFIGURATION.md
│   ├── CONFIGURATION.pdf
│   ├── csv-templates
│   │   ├── employees.csv
│   │   ├── facilities.csv
│   │   ├── finance.csv
│   │   ├── food.csv
│   │   ├── gamingSLT.csv
│   │   ├── gamingTG.csv
│   │   ├── HR-IT-GA.csv
│   │   ├── job-codes.csv
│   │   ├── mark.csv
│   │   ├── p2e.csv
│   │   ├── README.md
│   │   ├── security.csv
│   │   ├── surv.csv
│   │   ├── trueup2.csv
│   │   ├── trueup3.csv
│   │   └── trueup.csv
│   ├── governance-model.md
│   ├── HR-QUICKSTART.md
│   ├── HR-QUICKSTART.pdf
│   ├── INSTALLATION.md
│   ├── INSTALLATION.pdf
│   ├── IT-QUICKSTART.md
│   ├── IT-QUICKSTART.pdf
│   ├── PILOT-GUIDE.md
│   ├── PILOT-GUIDE.pdf
│   ├── product-boundaries.md
│   ├── TROUBLESHOOTING.md
│   ├── TROUBLESHOOTING.pdf
│   ├── USER-ROLES.md
│   └── USER-ROLES.pdf
├── freetds.conf
├── logs
│   └── app.log
├── migrations
│   ├── 001_hr_requests.sql
│   ├── 002_add_prox_card.sql
│   ├── 003_people.sql
│   ├── 004_hr_request_positions.sql
│   ├── 005_hr_request_enhancements.sql
│   ├── 006_hr_request_system_actions.sql
│   ├── 007_add_rehire_request_type.sql
│   ├── 008a_add_department_fields.sql
│   ├── 008_add_department_fields.sql
│   ├── 009_audit_log.sql
│   ├── 010_systems.sql
│   ├── 011_job_code_system.sql
│   ├── 012_connectors.sql
│   ├── 013_connector_imports.sql
│   ├── 014_reconciliation_results.sql
│   ├── 015_connector_group_system.sql
│   ├── 016_allow_null_import_id.sql
│   ├── 017_update_connector_group_system.sql
│   ├── 021_drop_and_recreate_connectorgroupmapping.sql
│   ├── 023_add_source_system_to_reconciliation_results.sql
│   ├── 024_reconciliation_links.sql
│   ├── 025_reconciliation_upsert_constraints.sql
│   ├── 026_service_account_flag.sql
│   ├── 027_people_custom_fields.sql
│   ├── 028_departments.sql
│   ├── 029_custom_field_person_type.sql
│   ├── 030_department_job_codes.sql
│   ├── 031_user_role_management.sql
│   ├── 032_alerts.sql
│   ├── 033_email_notifications.sql
│   ├── 034_email_template_groups.sql
│   ├── 035_job_code_is_management.sql
│   ├── 036_custom_fields_show_on_forms.sql
│   └── 037_hr_requests_apply_tracking.sql
├── modules
│   ├── leave-management
│   │   ├── config.php
│   │   ├── install.sql
│   │   ├── LeaveController.php
│   │   ├── LeaveEmailContext.php
│   │   ├── LeaveEventRepository.php
│   │   ├── LeaveManagementModule.php
│   │   ├── module.json
│   │   └── templates
│   │       ├── detail.php
│   │       ├── history.php
│   │       ├── index.php
│   │       └── new.php
│   └── README.md
├── PROJECT_CONTEXT.md
├── public
│   ├── assets
│   │   ├── app.css
│   │   └── table-utils.js
│   └── index.php
├── README.md
├── src
│   ├── Connectors
│   │   ├── ActiveDirectory
│   │   │   ├── ActiveDirectoryConnector.php
│   │   │   ├── config.php
│   │   │   ├── migrations
│   │   │   │   └── 001_initial.sql
│   │   │   └── README.md
│   │   ├── CMP
│   │   │   ├── CMPConnector.php
│   │   │   ├── config.php
│   │   │   ├── migrations
│   │   │   │   └── 001_initial.sql
│   │   │   └── README.md
│   │   ├── ConnectorInterface.php
│   │   ├── ConnectorManager.php
│   │   ├── PKMS
│   │   │   ├── config.php
│   │   │   ├── migrations
│   │   │   │   └── 001_initial.sql
│   │   │   ├── PKMSConnector.php
│   │   │   └── README.md
│   │   └── SDS
│   │       ├── config.php
│   │       ├── migrations
│   │       │   └── 001_initial.sql
│   │       ├── README.md
│   │       └── SDSConnector.php
│   ├── Controllers
│   │   ├── AdminController.php
│   │   ├── AlertController.php
│   │   ├── AuthController.php
│   │   ├── BaseController.php
│   │   ├── EmailNotificationsController.php
│   │   ├── HomeController.php
│   │   ├── HrController.php
│   │   ├── PersonController.php
│   │   ├── ReportingController.php
│   │   └── UserManagementController.php
│   ├── Database
│   │   └── Connection.php
│   ├── Http
│   │   ├── Flash.php
│   │   ├── Response.php
│   │   └── Router.php
│   ├── Repositories
│   │   ├── AdGroupMappingRepository.php
│   │   ├── AlertRepository.php
│   │   ├── AuditLogRepository.php
│   │   ├── ConnectorConfigRepository.php
│   │   ├── ConnectorGroupSystemRepository.php
│   │   ├── ConnectorImportRepository.php
│   │   ├── ConnectorRunRepository.php
│   │   ├── DepartmentRepository.php
│   │   ├── EmailEventRepository.php
│   │   ├── HrRequestActionRepository.php
│   │   ├── HrRequestPositionRepository.php
│   │   ├── HrRequestRepository.php
│   │   ├── HrRequestSystemActionRepository.php
│   │   ├── JobCodeRepository.php
│   │   ├── PeopleCustomFieldRepository.php
│   │   ├── PersonJobCodeRepository.php
│   │   ├── PersonRepository.php
│   │   ├── PortalUserRepository.php
│   │   ├── ReconciliationResultRepository.php
│   │   ├── ReportingRepository.php
│   │   └── SystemRepository.php
│   ├── Security
│   │   ├── AdAuth.php
│   │   ├── Session.php
│   │   └── Session.php.bak
│   ├── Services
│   │   ├── AlertService.php
│   │   ├── AuditSummary.php
│   │   ├── CoreEmailEvents.php
│   │   ├── EmailNotificationService.php
│   │   └── ReconciliationService.php
│   └── Views
│       └── View.php
├── storage
│   └── reports
└── templates
    ├── admin
    │   ├── access-matrix-full.php
    │   ├── access-matrix.php
    │   ├── ad-sync.php
    │   ├── alerts.php
    │   ├── connector-imports.php
    │   ├── connector-mappings.php
    │   ├── connectors.php
    │   ├── custom-fields.php
    │   ├── departments.php
    │   ├── edit-access-matrix.php
    │   ├── edit-connector.php
    │   ├── edit-custom-field.php
    │   ├── edit-department.php
    │   ├── edit-email-event.php
    │   ├── edit-job-code.php
    │   ├── edit-system.php
    │   ├── edit-user.php
    │   ├── email-notifications.php
    │   ├── job-codes.php
    │   ├── new-custom-field.php
    │   ├── new-department.php
    │   ├── new-job-code.php
    │   ├── new-system.php
    │   ├── new-user.php
    │   ├── reconciliation.php
    │   ├── systems.php
    │   └── users.php
    ├── auth
    │   └── login.php
    ├── home
    │   └── index.php
    ├── hr
    │   ├── audit-log.php
    │   ├── _custom_fields.php
    │   ├── new-hire.php
    │   ├── rehire.php
    │   ├── request-detail.php
    │   ├── requests.php
    │   ├── terminated-people.php
    │   ├── termination.php
    │   └── transfer.php
    ├── layout
    │   ├── footer.php
    │   └── header.php
    ├── people
    │   ├── edit.php
    │   └── index.php
    └── reporting
        ├── access-matrix.php
        ├── anniversaries.php
        ├── audit-trail.php
        ├── compliance-dashboard.php
        ├── employee-movement.php
        ├── executive-summary.php
        ├── ghost-access.php
        ├── hr-activity.php
        ├── hr-compliance.php
        ├── index.php
        ├── reconciliation.php
        └── turnover.php

40 directories, 228 files
