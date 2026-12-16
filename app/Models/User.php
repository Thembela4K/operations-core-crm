<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_DIRECTOR = 'director';

    /**
     * Reads everything a director can see, but writes nothing.
     */
    public const ROLE_MANAGING_DIRECTOR = 'managing_director';

    public const ROLE_RECEPTION = 'reception';

    public const ROLE_DEPARTMENT_USER = 'department_user';

    /**
     * The top role: formerly "super admin". One administrator role owns the
     * system, so there is no separate super-admin account to maintain.
     */
    public const ROLE_BUSINESS_ADMIN = 'business_admin';

    /** Human Resources: owns accounts, contracts, leave records and policies. */
    public const ROLE_HR = 'hr';

    /** Business Administration: one office administrator covering HR, Finance and Front Desk. */
    public const ROLE_OFFICE_ADMIN = 'office_admin';

    /**
     * Seniority inside a department. The role stays department_user; the level
     * says whether someone is a trainee, an intern, an officer or a head.
     */
    public const LEVEL_TRAINEE = 'Trainee';

    public const LEVEL_INTERN = 'Intern';

    public const LEVEL_OFFICER = 'Officer';

    public const LEVEL_HEAD = 'Head';

    public const LEVELS = [
        self::LEVEL_TRAINEE,
        self::LEVEL_INTERN,
        self::LEVEL_OFFICER,
        self::LEVEL_HEAD,
    ];

    /** Levels a departmental officer may create. */
    public const JUNIOR_LEVELS = [
        self::LEVEL_TRAINEE,
        self::LEVEL_INTERN,
    ];

    public const ROLES = [
        self::ROLE_BUSINESS_ADMIN => 'Business Development',
        self::ROLE_HR => 'Human Resources',
        self::ROLE_OFFICE_ADMIN => 'Office Administrator',
        self::ROLE_DIRECTOR => 'Director',
        self::ROLE_MANAGING_DIRECTOR => 'Managing Director',
        self::ROLE_RECEPTION => 'Front Desk Admin',
        self::ROLE_DEPARTMENT_USER => 'Department User',
    ];

    /**
     * Which roles may enter each module.
     *
     * Modules absent from this map are personal (tasks, projects, attendance,
     * leave, notifications) and open to every active user.
     *
     * finance and approvals are deliberately closed to department users: money
     * and the approval queue belong to reception, direction and analysis.
     */
    public const MODULE_ACCESS = [
        'clients' => [
            self::ROLE_BUSINESS_ADMIN,
            self::ROLE_DIRECTOR,
            self::ROLE_MANAGING_DIRECTOR,
            self::ROLE_RECEPTION,
            self::ROLE_DEPARTMENT_USER,
                    self::ROLE_OFFICE_ADMIN,
],
        'operations' => [
            self::ROLE_BUSINESS_ADMIN,
            self::ROLE_DIRECTOR,
            self::ROLE_MANAGING_DIRECTOR,
            self::ROLE_RECEPTION,
            self::ROLE_DEPARTMENT_USER,
                    self::ROLE_OFFICE_ADMIN,
],
        'documents' => [
            self::ROLE_BUSINESS_ADMIN,
            self::ROLE_DIRECTOR,
            self::ROLE_MANAGING_DIRECTOR,
            self::ROLE_RECEPTION,
            self::ROLE_DEPARTMENT_USER,
                    self::ROLE_OFFICE_ADMIN,
],
        'suppliers' => [
            self::ROLE_BUSINESS_ADMIN,
            self::ROLE_DIRECTOR,
            self::ROLE_MANAGING_DIRECTOR,
            self::ROLE_RECEPTION,
            self::ROLE_DEPARTMENT_USER,
                    self::ROLE_OFFICE_ADMIN,
],
        // Finance documents only: invoices and delivery notes.
        'finance_docs' => [
            self::ROLE_BUSINESS_ADMIN,
            self::ROLE_DIRECTOR,
            self::ROLE_MANAGING_DIRECTOR,
            self::ROLE_RECEPTION,
            // Department users reach the controllers, which restrict invoices to
            // the people who may create them (IT) and to their own department.
            self::ROLE_DEPARTMENT_USER,
                    self::ROLE_OFFICE_ADMIN,
],
        'finance' => [
            self::ROLE_DIRECTOR,
            self::ROLE_MANAGING_DIRECTOR,
            self::ROLE_RECEPTION,
                    self::ROLE_OFFICE_ADMIN,
],
        'approvals' => [
            self::ROLE_DIRECTOR,
            self::ROLE_MANAGING_DIRECTOR,
        ],
        'reports' => [
            self::ROLE_BUSINESS_ADMIN,
            self::ROLE_DIRECTOR,
            self::ROLE_MANAGING_DIRECTOR,
            self::ROLE_RECEPTION,
                    self::ROLE_OFFICE_ADMIN,
],
        // Accounts belong to Human Resources; Management keeps oversight.
        'users' => [
            self::ROLE_HR,
            self::ROLE_OFFICE_ADMIN,
            self::ROLE_DIRECTOR,
            self::ROLE_MANAGING_DIRECTOR,
        ],
        'admin' => [
            self::ROLE_HR,
            self::ROLE_OFFICE_ADMIN,
            self::ROLE_DIRECTOR,
            self::ROLE_MANAGING_DIRECTOR,
        ],
        // The policy library is read by everyone and maintained by HR.
        'policies' => [
            self::ROLE_HR,
            self::ROLE_OFFICE_ADMIN,
            self::ROLE_DIRECTOR,
            self::ROLE_MANAGING_DIRECTOR,
            self::ROLE_BUSINESS_ADMIN,
            self::ROLE_RECEPTION,
            self::ROLE_DEPARTMENT_USER,
        ],
    ];

    protected $fillable = [
        'staff_member_id',
        'department_id',
        'invited_by',
        'name',
        'username',
        'employee_no',
        'job_title',
        'email',
        'password',
        'role',
        'level',
        'is_active',
        'receives_submissions',
        'can_access_sppra',
        'invited_at',
        'invitation_accepted_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'receives_submissions' => 'boolean',
            'can_access_sppra' => 'boolean',
            'invited_at' => 'datetime',
            'invitation_accepted_at' => 'datetime',
            'attendance_prompted_on' => 'date',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function staffMember(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class);
    }

    public function invitedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function crmNotifications(): HasMany
    {
        return $this->hasMany(CrmNotification::class);
    }

    /**
     * Personal information (contact, addresses, emergency contact, banking).
     */
    public function profile(): HasOne
    {
        return $this->hasOne(UserProfile::class);
    }

    /**
     * Get the profile, creating an empty one on first access.
     */
    public function profileOrCreate(): UserProfile
    {
        return $this->profile()->firstOrCreate([]);
    }

    /**
     * Personal information belongs to the employee: only they may change it.
     * The business admin and directors may read every record (they maintain the
     * accounts), but never edit someone else's details.
     */
    public function canViewAllUserProfiles(): bool
    {
        return $this->hasRole(self::ROLE_BUSINESS_ADMIN, self::ROLE_DIRECTOR);
    }

    public function canViewUserProfile(User $target): bool
    {
        return $this->id === $target->id || $this->canViewAllUserProfiles();
    }

    /**
     * Only the owner may edit a profile.
     */
    /**
     * Account details are maintained by Human Resources; staff may not edit
     * their own record.
     */
    public function canEditUserProfile(User $target): bool
    {
        return $this->id === $target->id && $this->isHr();
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(UserInvitation::class);
    }

    public function hasRole(string ...$roles): bool
    {
        if (in_array($this->role, $roles, true)) {
            return true;
        }

        // The managing director sees everything a director sees; the read-only
        // rule is enforced on write requests, not here.
        return $this->role === self::ROLE_MANAGING_DIRECTOR
            && in_array(self::ROLE_DIRECTOR, $roles, true);
    }

    public function isDirector(): bool
    {
        return $this->role === self::ROLE_DIRECTOR;
    }

    public function isManagingDirector(): bool
    {
        return $this->role === self::ROLE_MANAGING_DIRECTOR;
    }

    /**
     * Attaching a document is allowed even for a read-only account: the
     * Managing Director may file papers without editing the record itself.
     */
    public function canUploadDocuments(): bool
    {
        return $this->hasRole(
            self::ROLE_BUSINESS_ADMIN,
            self::ROLE_DIRECTOR,
            self::ROLE_MANAGING_DIRECTOR,
            self::ROLE_RECEPTION,
            self::ROLE_OFFICE_ADMIN,
            self::ROLE_HR,
        );
    }

    public function isReadOnly(): bool
    {
        return $this->isManagingDirector();
    }

    public function canManage(): bool
    {
        return $this->hasRole(self::ROLE_BUSINESS_ADMIN, self::ROLE_RECEPTION);
    }


    /**
     * Client records are commercial: the front desk keeps them, and directors
     * may add or amend them as well.
     */

    /**
     * MIS and GIS do not work with the sales documents (quotations, orders,
     * job cards, delivery notes).
     */
    public function canAccessSalesWork(): bool
    {
        $name = \Illuminate\Support\Str::lower((string) $this->department?->name);

        return ! (str_contains($name, 'mis') || str_contains($name, 'gis'));
    }

    public function canManageClients(): bool
    {
        return $this->hasRole(self::ROLE_BUSINESS_ADMIN, self::ROLE_DIRECTOR, self::ROLE_MANAGING_DIRECTOR, self::ROLE_RECEPTION, self::ROLE_OFFICE_ADMIN);
    }


    /**
     * Recording spend: the front desk keeps the books, and directors may record
     * expenses as well. Invoices and payments stay with the front desk.
     */
    public function canManageExpenses(): bool
    {
        // Business Administration keeps the books; Business Development does not.
        return $this->hasRole(self::ROLE_DIRECTOR, self::ROLE_MANAGING_DIRECTOR, self::ROLE_RECEPTION, self::ROLE_OFFICE_ADMIN);
    }

    public function canCreateInvoices(): bool
    {
        return $this->is_active && ! $this->isReadOnly()
            && ($this->hasRole(self::ROLE_DIRECTOR, self::ROLE_RECEPTION, self::ROLE_OFFICE_ADMIN, self::ROLE_BUSINESS_ADMIN)
                || $this->isItOfficer());
    }

    public function canAccessInvoices(): bool
    {
        return $this->canAccessModule('finance') || $this->canCreateInvoices();
    }

    /**
     * Invoices and delivery notes are finance documents; the business admin is
     * allowed these two without the rest of finance.
     */
    public function canManageFinanceDocuments(): bool
    {
        // Invoices: Business Development may raise and issue them.
        return $this->hasRole(
            self::ROLE_BUSINESS_ADMIN,
            self::ROLE_DIRECTOR,
            self::ROLE_MANAGING_DIRECTOR,
            self::ROLE_RECEPTION,
            self::ROLE_OFFICE_ADMIN,
        );
    }

    /** Delivery notes are Business Administration's paperwork, not Business Development's. */
    public function canManageDeliveryNotes(): bool
    {
        return ! $this->isReadOnly() && $this->hasRole(
            self::ROLE_DIRECTOR,
            self::ROLE_RECEPTION,
            self::ROLE_OFFICE_ADMIN,
        );
    }

    public function canManageFinance(): bool
    {
        // Finance belongs to Business Administration; Business Development runs
        // operations and does not touch the books.
        return $this->hasRole(self::ROLE_RECEPTION, self::ROLE_OFFICE_ADMIN);
    }

    public function canDraftFinance(): bool
    {
        return $this->hasRole(self::ROLE_BUSINESS_ADMIN, self::ROLE_RECEPTION, self::ROLE_OFFICE_ADMIN, self::ROLE_DEPARTMENT_USER);
    }

    /**
     * Approval and release of funds belong to the directors. The business admin
     * administers the system but does not approve money or release funds.
     */
    public function canApproveFinance(): bool
    {
        return $this->hasRole(self::ROLE_DIRECTOR);
    }

    public function canViewReports(): bool
    {
        return $this->hasRole(self::ROLE_BUSINESS_ADMIN, self::ROLE_DIRECTOR, self::ROLE_RECEPTION);
    }

    public function canViewRequisitions(): bool
    {
        return $this->hasRole(self::ROLE_BUSINESS_ADMIN, self::ROLE_DIRECTOR, self::ROLE_RECEPTION);
    }

    public function canApproveRequisitions(): bool
    {
        // Directors approve the spend; the Managing Director confirms the release.
        return $this->role === self::ROLE_DIRECTOR;
    }

    /**
     * Approved funds are released by a director only.
     */
    public function canReleaseRequisitionFunds(): bool
    {
        // Confirming the release of funds is the Managing Director's step.
        return $this->isManagingDirector();
    }

    /**
     * Day-to-day requisition administration (edit, review, cancel). Separate
     * from releasing funds so the front desk can keep managing the paperwork
     * without being able to pay anything out.
     */
    public function canAdministerRequisitions(): bool
    {
        // Requisition paperwork is Business Administration and Management work.
        return $this->hasRole(
            self::ROLE_DIRECTOR,
            self::ROLE_MANAGING_DIRECTOR,
            self::ROLE_RECEPTION,
            self::ROLE_OFFICE_ADMIN,
        );
    }

    public function canFulfillRequisitions(): bool
    {
        return $this->canReleaseRequisitionFunds();
    }

    public function canReviewSubmissions(): bool
    {
        return $this->receives_submissions
            || $this->hasRole(self::ROLE_BUSINESS_ADMIN, self::ROLE_DIRECTOR, self::ROLE_RECEPTION);
    }

    public function canAccessSppra(): bool
    {
        return $this->can_access_sppra
            || $this->hasRole(self::ROLE_BUSINESS_ADMIN, self::ROLE_DIRECTOR, self::ROLE_RECEPTION);
    }

    public function canViewPortfolio(): bool
    {
        return $this->canManage() || $this->canReviewSubmissions() || $this->hasRole(self::ROLE_BUSINESS_ADMIN);
    }

    public function isBusinessAdmin(): bool
    {
        return $this->hasRole(self::ROLE_BUSINESS_ADMIN);
    }

    public function isOfficer(): bool
    {
        return $this->hasRole(self::ROLE_DEPARTMENT_USER) && $this->level === self::LEVEL_OFFICER;
    }

    public function isDepartmentHead(): bool
    {
        return $this->hasRole(self::ROLE_DEPARTMENT_USER) && $this->level === self::LEVEL_HEAD;
    }

    /**
     * The administrator roles and the front desk own staff accounts.
     *
     * The front desk onboards staff, but it may only create and edit ordinary
     * accounts — never a director or another administrator.
     */
    public function canManageUsers(): bool
    {
        return $this->hasRole(self::ROLE_HR, self::ROLE_OFFICE_ADMIN, self::ROLE_DIRECTOR, self::ROLE_MANAGING_DIRECTOR);
    }

    /** The audit trail is Management's to read. */
    public function canViewAuditLogs(): bool
    {
        return $this->hasRole(self::ROLE_DIRECTOR, self::ROLE_MANAGING_DIRECTOR);
    }

    /** Direct and ESSPRA tenders: Business Development coordinates, Management oversees. */
    public function canCoordinateTenders(): bool
    {
        return $this->is_active && ! $this->isReadOnly()
            && $this->hasRole(self::ROLE_BUSINESS_ADMIN, self::ROLE_DIRECTOR, self::ROLE_MANAGING_DIRECTOR);
    }

    public function canViewTenderTrackRecord(): bool
    {
        return $this->is_active && in_array($this->role, [self::ROLE_BUSINESS_ADMIN, self::ROLE_DIRECTOR], true);
    }

    /** Year plans are strategic: visible to Management only. */
    public function seesYearPlans(): bool
    {
        return $this->hasRole(self::ROLE_DIRECTOR, self::ROLE_MANAGING_DIRECTOR);
    }

    public function isHr(): bool
    {
        return $this->hasRole(self::ROLE_HR);
    }

    public function canAccessPeopleRecords(): bool
    {
        return $this->hasRole(self::ROLE_HR, self::ROLE_OFFICE_ADMIN, self::ROLE_DIRECTOR, self::ROLE_MANAGING_DIRECTOR);
    }

    /** Office Administration performs HR duties at Datamatics. */
    public function canChangeOwnPassword(): bool
    {
        return $this->is_active
            && $this->hasRole(self::ROLE_HR, self::ROLE_OFFICE_ADMIN, self::ROLE_DIRECTOR, self::ROLE_MANAGING_DIRECTOR);
    }

    /** HR handles password resets for active staff who cannot reset their own. */
    public function canResetStaffPassword(User $target): bool
    {
        return $this->is_active && $this->hasRole(self::ROLE_HR, self::ROLE_OFFICE_ADMIN)
            && $target->is_active && ! $target->canChangeOwnPassword();
    }

    /** Creating an account: Human Resources, with Management able to do the same. */
    public function canCreateAccounts(): bool
    {
        return $this->is_active && ! $this->isReadOnly()
            && $this->hasRole(self::ROLE_HR, self::ROLE_OFFICE_ADMIN, self::ROLE_DIRECTOR, self::ROLE_MANAGING_DIRECTOR);
    }

    /** Editing someone else's account details: Human Resources only. */
    public function canEditAccounts(): bool
    {
        return $this->is_active && ! $this->isReadOnly() && $this->hasRole(self::ROLE_HR, self::ROLE_OFFICE_ADMIN);
    }

    /**
     * Policy writing is Management's and HR's work; the Managing Director is
     * otherwise read-only but still writes here.
     */
    public function canManagePolicies(): bool
    {
        return $this->is_active
            && $this->hasRole(self::ROLE_HR, self::ROLE_OFFICE_ADMIN, self::ROLE_DIRECTOR, self::ROLE_MANAGING_DIRECTOR);
    }

    /**
     * Departmental officers and heads may add trainees and interns to their own
     * department without a business admin doing it for them.
     */
    public function canCreateTeamMembers(): bool
    {
        return $this->canManageUsers() || $this->isOfficer() || $this->isDepartmentHead();
    }

    /**
     * Company documents (trading licences, registrations, policies) are
     * uploaded and maintained by the business admin and directors; everyone
     * else may only read and download them.
     */
    public function canManageCompanyDocuments(): bool
    {
        return $this->canUploadDocuments();
    }

    /**
     * A person's account details are theirs alone: nobody edits another
     * account. Administrators may still add and remove accounts.
     */
    public function canEditUser(User $target): bool
    {
        return $this->id === $target->id;
    }

    public function canEditUsers(): bool
    {
        return false;
    }

    public function canDeleteUsers(): bool
    {
        return $this->hasRole(self::ROLE_HR, self::ROLE_OFFICE_ADMIN, self::ROLE_DIRECTOR, self::ROLE_MANAGING_DIRECTOR);
    }

    /**
     * The IT Officer is a department user inside the IT Department. Every
     * employee raises tickets; the IT Officer receives them, triages them and
     * turns procurement ones into requisitions addressed to the directors.
     *
     * The business admin keeps an override so the system owner is never locked
     * out of a stuck queue.
     */
    public function canTriageItTickets(): bool
    {
        if ($this->isBusinessAdmin()) {
            return true;
        }

        return $this->hasRole(self::ROLE_DEPARTMENT_USER)
            && (bool) $this->department?->is_it_department;
    }

    public function isItOfficer(): bool
    {
        return $this->hasRole(self::ROLE_DEPARTMENT_USER)
            && (bool) $this->department?->is_it_department;
    }

    /** IT can read its own purchase records without access to the Finance module. */
    public function canViewPurchases(): bool
    {
        return $this->is_active && ($this->canAccessModule('finance') || $this->isItOfficer());
    }

    public function canManageEquipment(): bool
    {
        return $this->is_active && ($this->isItOfficer() || $this->isBusinessAdmin());
    }

    /**
     * Suppliers are IT's register: the business admin and the IT department only.
     */
    public function canViewSuppliers(): bool
    {
        return $this->isBusinessAdmin() || $this->isItOfficer()
            || $this->hasRole(self::ROLE_RECEPTION, self::ROLE_OFFICE_ADMIN, self::ROLE_DIRECTOR, self::ROLE_MANAGING_DIRECTOR);
    }

    /**
     * Who may add or change suppliers: the business development manager, IT,
     * the front desk and directors.
     */
    public function canManageSuppliers(): bool
    {
        return $this->is_active && ! $this->isReadOnly()
            && ($this->hasRole(self::ROLE_BUSINESS_ADMIN, self::ROLE_DIRECTOR, self::ROLE_MANAGING_DIRECTOR, self::ROLE_RECEPTION) || $this->isItOfficer());
    }

    /**
     * Levels this actor may assign to a new team member.
     *
     * @return array<int, string>
     */
    /**
     * Levels this actor may assign to a new team member.
     *
     * Anyone who manages staff accounts (business admin, directors) may assign
     * any level. Departmental officers and heads, who only add their own juniors,
     * are limited to Trainee and Intern.
     *
     * @return array<int, string>
     */
    public function assignableLevels(): array
    {
        return $this->canManageUsers() ? self::LEVELS : self::JUNIOR_LEVELS;
    }

    /**
     * Roles this actor may assign when creating or editing a user.
     *
     * @return array<string, string>
     */
    public function assignableRoles(): array
    {
        // The front desk onboards staff, but never at administrator level.
        if ($this->hasRole(self::ROLE_RECEPTION)) {
            return [
                self::ROLE_DEPARTMENT_USER => self::ROLES[self::ROLE_DEPARTMENT_USER],
                self::ROLE_RECEPTION => self::ROLES[self::ROLE_RECEPTION],
            ];
        }

        if ($this->canManageUsers()) {
            return self::ROLES;
        }

        // Officers and heads may only ever create department members.
        return [self::ROLE_DEPARTMENT_USER => self::ROLES[self::ROLE_DEPARTMENT_USER]];
    }

    /**
     * Central module gate. Modules not listed in MODULE_ACCESS are personal
     * and open to every active user.
     */
    public function canAccessModule(string $module): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $roles = self::MODULE_ACCESS[$module] ?? null;

        return $roles === null || in_array($this->role, $roles, true);
    }

    /**
     * Roles that may see every department's records.
     */
    public function seesAllDepartments(): bool
    {
        return $this->hasRole(
            self::ROLE_BUSINESS_ADMIN,
            self::ROLE_DIRECTOR,
            self::ROLE_RECEPTION,
        );
    }

    /**
     * Who may see deadline pressure and workload across the whole company.
     *
     * This drives the *workload* aggregate only. Deadline pressure itself is a
     * personal list — see deadlinesArePersonalOnly().
     */
    public function canSeeCompanyDeadlines(): bool
    {
        return $this->hasRole(
            self::ROLE_BUSINESS_ADMIN,
            self::ROLE_DIRECTOR,
        );
    }

    /**
     * Management roles only ever see their own deadlines — never a colleague's,
     * including another director's. They still see everyone's workload.
     */
    public function deadlinesArePersonalOnly(): bool
    {
        return $this->hasRole(
            self::ROLE_BUSINESS_ADMIN,
            self::ROLE_DIRECTOR,
        );
    }

    /**
     * Everyone who works inside a department and should read that department's
     * operational records, even when they may only edit their own.
     */
    public function canViewDepartmentRecords(): bool
    {
        return $this->seesAllDepartments() || $this->hasRole(self::ROLE_DEPARTMENT_USER);
    }

    /**
     * Billing secrets (VAT/tax number, billing mailbox) and money totals are
     * for company-scope roles only. Department staff see the client for work
     * context, not the commercial detail.
     */
    public function canViewClientFinancials(): bool
    {
        return $this->seesAllDepartments();
    }

    public function canManageAttendance(): bool
    {
        return $this->hasRole(self::ROLE_BUSINESS_ADMIN, self::ROLE_RECEPTION);
    }

    /**
     * Leave is approved by management, not by reception, so approval is kept
     * separate from attendance administration.
     */
    /**
     * Payroll is prepared by a director or the business admin.
     */
    public function canManagePayroll(): bool
    {
        return $this->hasRole(self::ROLE_DIRECTOR);
    }

    /**
     * Debtors and creditors: directors record and amend the entries.
     */
    public function canManageLedger(): bool
    {
        return $this->hasRole(self::ROLE_DIRECTOR);
    }

    public function canApproveLeave(): bool
    {
        // Leave is approved by Management and by Human Resources in Business Administration.
        return $this->hasRole(self::ROLE_DIRECTOR, self::ROLE_MANAGING_DIRECTOR, self::ROLE_HR, self::ROLE_OFFICE_ADMIN);
    }

    /**
     * Keeping the public holiday calendar up to date is administrative, not an
     * approval, so the business admin still maintains it.
     */
    public function canManageHolidays(): bool
    {
        return $this->hasRole(self::ROLE_BUSINESS_ADMIN, self::ROLE_DIRECTOR, self::ROLE_MANAGING_DIRECTOR, self::ROLE_HR, self::ROLE_OFFICE_ADMIN);
    }

    public function canViewAllLeave(): bool
    {
        return $this->hasRole(self::ROLE_BUSINESS_ADMIN, self::ROLE_DIRECTOR, self::ROLE_MANAGING_DIRECTOR, self::ROLE_RECEPTION, self::ROLE_OFFICE_ADMIN, self::ROLE_HR);
    }

    /**
     * Management and reporting roles may see every employee's projects.
     * Everyone else only sees their own.
     */
    public function canViewAllProjects(): bool
    {
        return $this->hasRole(
            self::ROLE_BUSINESS_ADMIN,
            self::ROLE_DIRECTOR,
            self::ROLE_RECEPTION,
        );
    }

    public function canAdministerProjects(): bool
    {
        return $this->hasRole(self::ROLE_BUSINESS_ADMIN, self::ROLE_DIRECTOR, self::ROLE_MANAGING_DIRECTOR);
    }

    public function displayLogin(): string
    {
        return $this->username ?: (string) $this->email;
    }
}
