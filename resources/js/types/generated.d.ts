declare namespace App {
    namespace Data {
        export type AccountOptionData = {
            id: number;
            officeId: number;
            officeName: string;
            name: string;
            type: string;
            balanceCents: number;
            balanceFormatted: string;
        };
        export type AccountRowData = {
            id: number;
            officeId: number;
            officeName: string;
            name: string;
            type: App.Enums.AccountType;
            typeLabel: string;
            currency: string;
            openingBalanceCents: number;
            openingBalanceFormatted: string;
            openingDate: string;
            balanceCents: number;
            balanceFormatted: string;
            active: boolean;
            canEdit: boolean;
            openingLocked: boolean;
        };
        export type AccountStatementRowData = {
            id: number;
            entryDate: string;
            description: string;
            direction: App.Enums.Direction;
            inCents: number;
            inFormatted: string;
            outCents: number;
            outFormatted: string;
            runningCents: number;
            runningFormatted: string;
        };
        export type AttachmentData = {
            id: number;
            kind: App.Enums.AttachmentKind;
            kindLabel: string;
            name: string;
            mime: string;
            sizeBytes: number;
            uploadedBy: string | null;
            uploadedAt: string;
            canDelete: boolean;
        };
        export type AttendanceBreakData = {
            fromLabel: string;
            toLabel: string | null;
            reason: string | null;
        };
        export type AttendanceEmployeeOptionData = {
            id: number;
            name: string;
        };
        export type AttendanceFiltersData = {
            q: string;
            employee: number | null;
            status: string;
            from: string | null;
            to: string | null;
            sort: string;
            direction: string;
            perPage: number;
        };
        export type AttendancePresenceData = {
            employeeId: number;
            name: string;
            state: string;
            stateLabel: string;
            since: string | null;
            sinceLabel: string;
            todayMinutes: number;
            todayFormatted: string;
            sessionId: number | null;
            checkedInLabel: string | null;
            plannedEndLabel: string | null;
            overdue: boolean;
            suggestedEndLocal: string | null;
            breakReason: string | null;
        };
        export type AttendanceSessionData = {
            id: number;
            employeeId: number;
            employeeName: string;
            startedAt: string;
            endedAt: string | null;
            startedAtLocal: string;
            endedAtLocal: string | null;
            status: App.Enums.AttendanceStatus;
            statusLabel: string;
            reviewStatus: App.Enums.AttendanceReviewStatus;
            reviewLabel: string;
            source: App.Enums.AttendanceSource;
            sourceLabel: string;
            workedMinutes: number;
            workedFormatted: string;
            report: string | null;
            blockers: string | null;
            isOpen: boolean;
            breaks: App.Data.AttendanceBreakData[];
        };
        export type AttendanceSettingsData = {
            autoCloseTime: string;
            paidBreakMinutes: number;
            selfCorrectionEnabled: boolean;
            selfCorrectionHours: number;
        };
        export type AttentionContractData = {
            id: number;
            clientId: number | null;
            clientName: string;
            amountCents: number;
            direction: App.Enums.Direction;
            cycleLabel: string;
            startsOn: string;
            endsOn: string | null;
            reason: string;
        };
        export type AuditLogRowData = {
            id: number;
            event: string;
            description: string;
            subjectType: string | null;
            subjectId: number | null;
            causerName: string | null;
            causerId: number | null;
            createdAt: string;
            changes: Record<string, any>;
            reason: string | null;
        };
        export type AuthData = {
            user: App.Data.UserData | null;
            role: App.Enums.Role | null;
        };
        export type ClientEventData = {
            id: number;
            type: App.Enums.ClientEventType;
            typeLabel: string;
            category: App.Enums.EventCategory;
            importance: number;
            occurredAt: string;
            precision: App.Enums.DatePrecision;
            dateLabel: string;
            year: number;
            month: string;
            actorName: string | null;
            actorType: App.Enums.ActorType;
            summary: string;
            body: string | null;
            link: string | null;
            pinned: boolean;
            recordedLater: string | null;
            redacted: boolean;
            abilities: {
                pin: boolean;
                redact: boolean;
            };
        };
        export type ClientFiltersData = {
            q: string;
            sort: string;
            direction: string;
            perPage: number;
            lifecycle: string;
            tag: number | null;
            wilaya: string;
            source: string;
            missing: string;
        };
        export type ClientImportPreviewData = {
            token: string;
            fileName: string;
            totalCount: number;
            validCount: number;
            invalidCount: number;
            duplicateCount: number;
            rows: App.Data.ClientImportRowData[];
        };
        export type ClientImportRowData = {
            line: number;
            status: string;
            name: string | null;
            phoneDisplay: string | null;
            reason: string | null;
        };
        export type ClientOptionData = {
            id: number;
            name: string;
            code: string | null;
        };
        export type ClientRowData = {
            id: number;
            code: string | null;
            name: string;
            legalName: string | null;
            lifecycle: App.Enums.ClientLifecycle;
            lifecycleLabel: string;
            contact: string | null;
            phone: string | null;
            phoneDisplay: string | null;
            email: string | null;
            address: string | null;
            notes: string | null;
            wilaya: string | null;
            tags: App.Data.TagData[];
            openBalanceCents: number | null;
            openBalanceFormatted: string | null;
            nextDueOn: string | null;
            lastInteractionAt: string | null;
            abilities: {
                view: boolean;
                update: boolean;
                delete: boolean;
            };
        };
        export type ClientShowData = {
            id: number;
            code: string | null;
            name: string;
            legalName: string | null;
            kind: App.Enums.ClientKind;
            kindLabel: string;
            lifecycle: App.Enums.ClientLifecycle;
            lifecycleLabel: string;
            clientSince: string | null;
            clientSincePrecision: App.Enums.DatePrecision | null;
            clientSinceLabel: string | null;
            source: App.Enums.ClientSource | null;
            sourceLabel: string | null;
            referredBy: App.Data.ClientOptionData | null;
            parent: App.Data.ClientOptionData | null;
            industry: string | null;
            contact: string | null;
            phone: string | null;
            phoneDisplay: string | null;
            email: string | null;
            address: string | null;
            wilaya: string | null;
            city: string | null;
            website: string | null;
            preferredLanguage: App.Enums.Language;
            legal: {
                nif: string | null;
                nis: string | null;
                rc: string | null;
                ai: string | null;
                rib: string | null;
            } | null;
            notes: string | null;
            tags: App.Data.TagData[];
            createdAt: string;
            abilities: {
                update: boolean;
                delete: boolean;
                annotate: boolean;
                viewLegal: boolean;
                viewBilling: boolean;
                recordHistory: boolean;
                moderateTimeline: boolean;
            };
        };
        export type ContactData = {
            id: number;
            name: string;
            jobTitle: string | null;
            isPrimary: boolean;
            isBilling: boolean;
            isTechnical: boolean;
            isDecisionMaker: boolean;
            phone: string | null;
            phoneDisplay: string | null;
            phoneIsWhatsapp: boolean;
            whatsappUrl: string | null;
            email: string | null;
            preferredLanguage: App.Enums.Language | null;
            notes: string | null;
            leftOn: string | null;
        };
        export type ContractClientOptionData = {
            id: number;
            name: string;
        };
        export type ContractData = {
            id: number;
            clientId: number | null;
            clientName: string;
            partyName: string;
            supplierId: number | null;
            categoryId: number | null;
            categoryName: string | null;
            title: string | null;
            displayName: string;
            type: App.Enums.ContractType;
            typeLabel: string;
            direction: App.Enums.Direction;
            directionLabel: string;
            amountCents: number;
            cycle: App.Enums.Cycle;
            cycleLabel: string;
            startsOn: string;
            endsOn: string | null;
            status: App.Enums.ContractStatus;
            statusLabel: string;
            autoRenew: boolean;
            notes: string | null;
            attachmentName: string | null;
            createdAt: string;
            abilities: {
                view: boolean;
                update: boolean;
                changeStatus: boolean;
                downloadAttachment: boolean;
            };
        };
        export type ContractFiltersData = {
            q: string;
            status: string;
            client: number | null;
            sort: string;
            direction: string;
            perPage: number;
        };
        export type ContractLineData = {
            id: number;
            serviceId: number | null;
            serviceName: string | null;
            serviceReference: string | null;
            description: string;
            quantity: number;
            unitAmountCents: number;
            amountCents: number;
        };
        export type CorrectionRequestData = {
            id: number;
            sessionId: number;
            employeeId: number;
            employeeName: string;
            startedAt: string;
            endedAt: string | null;
            proposedStartedAt: string | null;
            proposedEndedAt: string;
            note: string | null;
            createdAt: string;
            status: App.Enums.CorrectionStatus;
            statusLabel: string;
        };
        export type CredentialData = {
            id: number;
            label: string;
            kind: App.Enums.CredentialKind;
            kindLabel: string;
            multiline: boolean;
            url: string | null;
            username: string | null;
            owner: App.Enums.CredentialOwner;
            ownerLabel: string;
            sensitivity: App.Enums.CredentialSensitivity;
            serviceId: number | null;
            serviceName: string | null;
            rotateEveryDays: number | null;
            rotatedAt: string | null;
            rotationDueOn: string | null;
            rotationDue: boolean;
            expiresOn: string | null;
            expired: boolean;
            createdBy: string | null;
        };
        export type CurrentPeriodRowData = {
            contractId: number;
            partyName: string;
            typeLabel: string;
            direction: App.Enums.Direction;
            amountCents: number;
            amountFormatted: string;
            cycleLabel: string;
            periodStart: string;
            periodEnd: string;
        };
        export type DeclinedRenewalData = {
            dueId: number;
            clientId: number;
            clientName: string;
            contractId: number | null;
            contractName: string | null;
            renewalOn: string | null;
            amountCents: number;
            reasonLabel: string | null;
            detail: string | null;
            declinedAt: string | null;
        };
        export type DemoDueRowData = {
            id: number;
            client: string;
            clientArabic: string;
            phone: string;
            dueOn: string;
            status: string;
            direction: string;
            amountCents: number;
            amountFormatted: string;
        };
        export type DevUiData = {
            title: string;
            clientNameArabic: string;
            amountCents: number;
            amountFormatted: string;
            date: string;
            offices: App.Data.OfficeOptionData[];
            accounts: App.Data.AccountOptionData[];
            rows: App.Data.DemoDueRowData[];
            forecast: App.Data.ForecastPointData[];
            statuses: Record<string, string>;
            tabCounts: Record<string, number>;
            total: number;
            currentPage: number;
            perPage: number;
            sort: string | null;
            direction: string;
            search: string;
            statusFilter: string | null;
            activeTab: string;
            officeFilter: string | null;
            from: string | null;
            to: string | null;
        };
        export type DuePostponementData = {
            oldDueOn: string;
            newDueOn: string;
            reason: string;
            userName: string;
            at: string | null;
        };
        export type DueRowData = {
            id: number;
            contractId: number | null;
            clientId: number | null;
            employeeId: number | null;
            partyName: string;
            partyType: string;
            description: string | null;
            kind: App.Enums.DueKind;
            kindLabel: string;
            direction: App.Enums.Direction;
            directionLabel: string;
            period: string | null;
            dueOn: string | null;
            amountDueCents: number;
            amountPaidCents: number;
            remainingCents: number;
            creditCents: number;
            status: App.Enums.DueStatus;
            statusLabel: string;
            isOverdue: boolean;
            canceledReason: string | null;
            postponements: App.Data.DuePostponementData[];
            abilities: {
                postpone: boolean;
                cancel: boolean;
                pay: boolean;
                settleBeforeKhazna: boolean;
                remind: boolean;
                advance: boolean;
                adjust: boolean;
            };
        };
        export type EmployeeData = {
            id: number;
            name: string;
            phone: string | null;
            title: string | null;
            hireDate: string | null;
            status: App.Enums.EmployeeStatus;
            statusLabel: string;
            contractType: App.Enums.EmploymentType;
            contractTypeLabel: string;
            expectedMinutesPerDay: number;
            workDays: number[];
            scheduleStart: string | null;
            scheduleEnd: string | null;
            hasAttendanceCode: boolean;
            attendanceCodeSetAt: string | null;
        };
        export type EmployeeWithSalaryData = {
            employee: App.Data.EmployeeData;
            currentSalaryCents: number | null;
            currentSalaryFormatted: string | null;
            hourlyRateCents: number | null;
            hourlyRateFormatted: string | null;
            salaryHistory: App.Data.SalaryHistoryData[];
        };
        export type FlashData = {
            success: string | null;
            error: string | null;
            info: string | null;
            warning: string | null;
            toast: {
                type: string;
                message: string;
            } | null;
        };
        export type ForecastPointData = {
            label: string;
            inflow: number;
            outflow: number;
            balance: number;
        };
        export type HolidayData = {
            id: number;
            date: string;
            weekday: string;
            label: string;
        };
        export type InteractionData = {
            id: number;
            clientId: number;
            clientName: string;
            contactName: string | null;
            channel: App.Enums.InteractionChannel;
            channelLabel: string;
            direction: App.Enums.InteractionDirection;
            occurredAt: string;
            summary: string;
            details: string | null;
            followUpOn: string | null;
            followUpUserName: string | null;
            followUpOverdue: boolean;
            followUpDone: boolean;
        };
        export type LeaveEntryData = {
            id: number;
            employeeId: number;
            employeeName: string;
            type: string;
            typeLabel: string;
            from: string;
            to: string;
            workDays: number;
            reason: string | null;
        };
        export type MilestoneData = {
            id: number;
            position: number;
            label: string;
            amountCents: number;
            paidCents: number;
            dueOn: string | null;
            trigger: App.Enums.MilestoneTrigger;
            deliveredAt: string | null;
            requestedAt: string | null;
            dueStatus: App.Enums.DueStatus | null;
            waitingForDelivery: boolean;
            locked: boolean;
            canDeliver: boolean;
            canRequest: boolean;
        };
        export type MonthlySummaryRowData = {
            employeeId: number;
            name: string;
            expectedMinutes: number;
            workedMinutes: number;
            toMakeUpMinutes: number;
            extraMinutes: number;
            expectedFormatted: string;
            workedFormatted: string;
            toMakeUpFormatted: string;
            extraFormatted: string;
            daysWorked: number;
            daysOff: number;
            notChecked: number;
            sessionsUrl: string;
        };
        export type NoteData = {
            id: number;
            kind: App.Enums.NoteKind;
            kindLabel: string;
            body: string;
            pinned: boolean;
            authorName: string | null;
            createdAt: string;
            edited: boolean;
            abilities: {
                update: boolean;
                delete: boolean;
            };
        };
        export type OfficeOptionData = {
            id: number;
            name: string;
            city: string;
        };
        export type OfficeRowData = {
            id: number;
            name: string;
            city: string;
            active: boolean;
            usersCount: number;
        };
        export type PaymentAccountData = {
            id: number;
            officeId: number;
            officeName: string;
            name: string;
            typeLabel: string;
        };
        export type PaymentRowData = {
            id: number;
            dueId: number;
            dueLabel: string;
            amountCents: number;
            amountFormatted: string;
            paidOn: string;
            methodLabel: string;
            reference: string | null;
            accountName: string;
            recordedBy: string | null;
            hasReceipt: boolean;
            isReversed: boolean;
            reversalReason: string | null;
            canReverse: boolean;
        };
        export type PayrollLineData = {
            employeeId: number;
            employeeName: string;
            salaryCents: number;
            bonusCents: number;
            deductionCents: number;
            advanceCents: number;
            netCents: number;
            state: string;
            dueId: number | null;
            note: string | null;
        };
        export type RenewalRowData = {
            contractId: number;
            contractName: string;
            cycleLabel: string;
            clientId: number;
            clientName: string;
            services: {
                id: number;
                name: string;
            }[];
            amountCents: number;
            renewalOn: string;
            timingLabel: string;
            tab: string;
            state: App.Enums.RenewalState | null;
            stateLabel: string | null;
            lastContactAt: string | null;
            step: number | null;
            stepLabel: string | null;
            toContact: boolean;
            paidThrough: string | null;
            canDecline: boolean;
            declineEndsOn: string;
            canEndServices: boolean;
        };
        export type SalaryHistoryData = {
            id: number;
            amountCents: number;
            amountFormatted: string;
            effectiveFrom: string;
        };
        export type ServiceDeadlineData = {
            id: number;
            serviceId: number;
            serviceName: string;
            serviceKindLabel: string;
            clientId: number;
            clientName: string;
            kind: App.Enums.DeadlineKind;
            kindLabel: string;
            label: string;
            dueOn: string;
            daysLeft: number;
            status: App.Enums.DeadlineStatus;
            statusLabel: string;
            recurs: App.Enums.DeadlineRecurs;
            source: App.Enums.DeadlineSource;
            assignedTo: number | null;
            responsibleName: string | null;
            handledOn: string | null;
            handledNote: string | null;
            handlerName: string | null;
            handledPhrase: string;
            proposedOn: string | null;
            canManage: boolean;
        };
        export type ServiceFiltersData = {
            q: string;
            sort: string;
            direction: string;
            perPage: number;
            kind: string;
            status: string;
            assigned: string;
            supplier: number | null;
            managedBy: string;
            legacy: boolean;
        };
        export type ServiceKindData = {
            value: App.Enums.ServiceKind;
            label: string;
            usesHostname: boolean;
            identifierLabel: string | null;
            isApp: boolean;
            fields: {
                key: string;
                label: string;
                type: string;
                options?: {
                    value: string;
                    label: string;
                }[];
                hint?: string;
            }[];
            deadlinePrompts: {
                kind: string;
                label: string;
            }[];
        };
        export type ServiceMonitorData = {
            id: number;
            kind: App.Enums.MonitorKind;
            kindLabel: string;
            target: string;
            expected: string[] | null;
            intervalMinutes: number;
            enabled: boolean;
            status: App.Enums.MonitorStatus;
            statusLabel: string;
            detail: string | null;
            lastCheckedAt: string | null;
            lastChangedAt: string | null;
            days: {
                date: string;
                up: number;
                total: number;
            }[];
            uptime30: number | null;
            quiet: boolean;
            canManage: boolean;
        };
        export type ServiceRowData = {
            id: number;
            reference: string;
            name: string;
            kind: App.Enums.ServiceKind;
            kindLabel: string;
            status: App.Enums.ServiceStatus;
            statusLabel: string;
            hostname: string | null;
            identifier: string | null;
            clientId: number;
            clientName: string;
            assigneeName: string | null;
            managedByLabel: string;
            supplierName: string | null;
            isLegacy: boolean;
            activatedOn: string | null;
            endedOn: string | null;
            endReasonLabel: string | null;
            paidThrough: string | null;
        };
        export type ServiceShowData = {
            id: number;
            reference: string;
            name: string;
            kind: App.Enums.ServiceKind;
            kindLabel: string;
            status: App.Enums.ServiceStatus;
            statusLabel: string;
            hostname: string | null;
            identifier: string | null;
            identifierLabel: string | null;
            clientId: number;
            clientName: string;
            clientCode: string | null;
            serviceTypeId: number;
            typeName: string;
            assignedTo: number | null;
            assigneeName: string | null;
            managedBy: App.Enums.ManagedBy;
            managedByLabel: string;
            supplierId: number | null;
            supplierName: string | null;
            orderedOn: string | null;
            startedOn: string | null;
            activatedOn: string | null;
            suspendedOn: string | null;
            endedOn: string | null;
            endReasonLabel: string | null;
            warrantyUntil: string | null;
            underWarranty: boolean;
            isLegacy: boolean;
            details: Record<string, any>;
            detailsDisplay: {
                label: string;
                value: string;
                type: string;
            }[];
            description: string | null;
            replacedBy: {
                id: number;
                name: string;
                reference: string;
            } | null;
            replaces: {
                id: number;
                name: string;
                reference: string;
            } | null;
            paidThrough: string | null;
            abilities: {
                update: boolean;
                annotate: boolean;
                upload: boolean;
                classify: boolean;
            };
        };
        export type ServiceTypeOptionData = {
            id: number;
            kind: App.Enums.ServiceKind;
            name: string;
            defaultCycle: string | null;
            defaultUnitAmountCents: number | null;
            unitLabel: string | null;
            defaultSupplierId: number | null;
            warrantyMonths: number | null;
            active: boolean;
        };
        export type SettingsData = {
            appName: string;
            locale: string;
            displayTimezone: string;
            weekStartsOn: string;
            currency: string;
            currencySymbol: string;
        };
        export type SettingsPageData = {
            weekStart: string;
            reminderTemplate: string;
            currencyLabel: string;
            salaryDueDay: number;
            milestonePaymentTermDays: number;
            weekStartOptions: Record<string, string>;
            renewalLadder: Record<string, string>;
            renewalCycles: Record<string, string>;
            renewalTemplates: Record<string, Record<string, string>>;
            storeTargetApiMonth: number;
            storeTargetApiDay: number;
            suspensionAfterDays: number;
            monitorQuietDays: number;
        };
        export type TagData = {
            id: number;
            name: string;
            color: string;
        };
        export type TriageFiltersData = {
            tab: string;
            direction: string;
            kind: string;
            client: number | null;
        };
        export type TriageTabData = {
            value: string;
            label: string;
            count: number;
            collectCents: number | null;
            payCents: number | null;
        };
        export type UserData = {
            id: number;
            name: string;
            email: string;
            role: App.Enums.Role | null;
            officeId: number | null;
            active: boolean;
            avatar: string | null;
            emailVerifiedAt: string | null;
            createdAt: string | null;
            updatedAt: string | null;
            twoFactorEnabled: boolean;
            abilities: Record<string, boolean>;
        };
        export type UserRowData = {
            id: number;
            name: string;
            email: string;
            role: App.Enums.Role;
            roleLabel: string;
            officeId: number | null;
            officeName: string | null;
            ownAccountId: number | null;
            ownAccountName: string | null;
            active: boolean;
            isSelf: boolean;
            vaultAccess: boolean;
            canUseVault: boolean;
            twoFactor: boolean;
        };
        export type VaultPanelData = {
            configured: boolean;
            canUse: boolean;
            count: number;
            credentials: App.Data.CredentialData[] | null;
            services: {
                id: number;
                name: string;
            }[];
            kinds: {
                value: string;
                label: string;
                multiline: boolean;
            }[];
            owners: {
                value: string;
                label: string;
            }[];
            sensitivities: {
                value: string;
                label: string;
            }[];
            showSeconds: number;
            suggestedRotationDays: number;
        };
        export type WorkDashboardData = {
            name: string;
            state: string;
            serverNow: string;
            sessionStartedAt: string | null;
            breakStartedAt: string | null;
            todayWorkedMinutes: number;
            today: App.Data.WorkHoursPeriodData;
            week: App.Data.WorkHoursPeriodData;
            month: App.Data.WorkHoursPeriodData;
            recent: App.Data.WorkSessionData[];
            correction: {
                id: number;
                label: string;
                endTime: string;
            } | null;
            reportPrompt: {
                id: number;
                label: string;
            } | null;
            plannedEndLabel: string | null;
            askStopTimeAfter: string | null;
            fixWindowDays: number;
            selfCorrectionEnabled: boolean;
        };
        export type WorkHoursPeriodData = {
            expectedMinutes: number;
            workedMinutes: number;
            remainingMinutes: number;
            extraMinutes: number;
            behindBeforeTodayMinutes: number;
            expectedFormatted: string;
            workedFormatted: string;
            remainingFormatted: string;
            extraFormatted: string;
            behindBeforeTodayFormatted: string;
        };
        export type WorkSessionData = {
            id: number;
            dateLabel: string;
            startLabel: string;
            endLabel: string | null;
            workedMinutes: number;
            workedFormatted: string;
            autoClosed: boolean;
            report: string | null;
            blockers: string | null;
            canFix: boolean;
            fixPending: boolean;
        };
    }
    namespace Enums {
        export type AccountType =
            "cash" | "ccp" | "bank" | "other" | "historical";
        export type ActorType = "user" | "system" | "import";
        export type AdjustmentType = "advance" | "bonus" | "deduction";
        export type AttachmentKind =
            | "contract_scan"
            | "spec"
            | "design"
            | "screenshot"
            | "document"
            | "other";
        export type AttendanceReviewStatus = "ok" | "needs_review" | "approved";
        export type AttendanceSource = "discord" | "web" | "admin";
        export type AttendanceStatus = "open" | "closed" | "auto_closed";
        export type Capability =
            | "clients.view"
            | "clients.manage"
            | "clients.import"
            | "clients.legal"
            | "notes.manage"
            | "services.view"
            | "services.create"
            | "services.manage"
            | "catalog.manage"
            | "billing.view"
            | "billing.manage"
            | "costs.manage"
            | "money.view"
            | "forecast.view"
            | "money.admin"
            | "attendance.view"
            | "attendance.edit"
            | "team.manage"
            | "insights.margin"
            | "vault.use"
            | "vault.audit"
            | "users.manage"
            | "offices.manage"
            | "settings.manage"
            | "audit.view";
        export type CategoryKind = "cost" | "income";
        export type ClientEventType =
            | "client.added"
            | "client.updated"
            | "client.lifecycle_changed"
            | "history.milestone"
            | "contact.added"
            | "contact.updated"
            | "contact.left"
            | "file.attached"
            | "note.added"
            | "decision.recorded"
            | "warning.added"
            | "interaction.logged"
            | "follow_up.completed"
            | "reminder.sent"
            | "contract.created"
            | "contract.amended"
            | "contract.status_changed"
            | "due.created"
            | "due.postponed"
            | "due.canceled"
            | "due.overdue"
            | "payment.recorded"
            | "payment.reversed"
            | "history.payments_imported"
            | "milestone.delivered"
            | "milestone.requested"
            | "due.adjusted"
            | "service.ordered"
            | "service.started"
            | "service.activated"
            | "service.suspended"
            | "service.resumed"
            | "service.ended"
            | "service.reactivated"
            | "service.replaced"
            | "service.changed"
            | "service.assigned"
            | "renewal.notified"
            | "renewal.confirmed"
            | "renewal.declined"
            | "renewal.paid"
            | "deadline.handled"
            | "deadline.missed"
            | "monitor.down"
            | "monitor.recovered"
            | "monitor.moved_away"
            | "credential.added"
            | "credential.rotated"
            | "credential.removed";
        export type ClientKind = "company" | "individual";
        export type ClientLifecycle = "prospect" | "active" | "former";
        export type ClientSource =
            "referral" | "crm" | "website" | "social" | "walk_in" | "other";
        export type ContractStatus = "active" | "paused" | "canceled";
        export type ContractType =
            "saas_renewal" | "custom_project" | "recurring_cost";
        export type CorrectionStatus = "pending" | "approved" | "rejected";
        export type CredentialAction =
            | "created"
            | "revealed"
            | "updated"
            | "rotated"
            | "deleted"
            | "denied";
        export type CredentialKind =
            | "login"
            | "ssh_key"
            | "api_key"
            | "recovery_codes"
            | "auth_code"
            | "certificate"
            | "secure_note";
        export type CredentialOwner = "us" | "client";
        export type CredentialSensitivity = "normal" | "high";
        export type CurrentPeriodStatus =
            "paid_before_khazna" | "partly_paid" | "unpaid";
        export type Cycle = "monthly" | "quarterly" | "yearly" | "once";
        export type DatePrecision = "exact" | "day" | "month" | "year";
        export type DeadlineKind =
            | "registry_expiry"
            | "hosting_expiry"
            | "ssl_expiry"
            | "store_membership"
            | "store_target_api"
            | "certificate"
            | "license"
            | "custom";
        export type DeadlineRecurs = "none" | "yearly";
        export type DeadlineSource = "manual" | "monitor";
        export type DeadlineStatus =
            "open" | "handled" | "missed" | "dismissed" | "closed";
        export type Direction = "in" | "out";
        export type DueKind =
            "saas" | "project" | "salary" | "expense" | "other";
        export type DueStatus = "pending" | "partial" | "paid" | "canceled";
        export type EmailProvider =
            | "cpanel"
            | "google_workspace"
            | "microsoft_365"
            | "zoho"
            | "own_server"
            | "other";
        export type EmployeeStatus = "active" | "inactive";
        export type EmploymentType =
            "fixed_monthly" | "hourly" | "part_time" | "freelancer";
        export type EventAudience = "general" | "billing" | "vault" | "owner";
        export type EventCategory =
            | "relationship"
            | "communication"
            | "billing"
            | "service"
            | "technical"
            | "support"
            | "commercial"
            | "internal";
        export type InteractionChannel =
            | "call"
            | "whatsapp"
            | "email"
            | "meeting"
            | "visit"
            | "sms"
            | "other";
        export type InteractionDirection = "inbound" | "outbound";
        export type InteractionOutcome =
            "positive" | "neutral" | "negative" | "no_answer";
        export type Language = "fr" | "ar" | "en" | "mzb";
        export type LeaveStatus = "pending" | "approved" | "rejected";
        export type LeaveType = "paid" | "unpaid" | "sick";
        export type ManagedBy = "us" | "client" | "third_party";
        export type MilestoneTrigger = "date" | "delivery";
        export type MonitorKind =
            | "http"
            | "ssl"
            | "dns_mx"
            | "dns_a"
            | "rdap_expiry"
            | "app_store_version";
        export type MonitorStatus = "unknown" | "up" | "warning" | "down";
        export type NoteKind = "note" | "decision" | "warning" | "runbook";
        export type NotificationType =
            | "renewal"
            | "deadline_soon"
            | "deadline_missed"
            | "monitor"
            | "follow_up"
            | "due_overdue"
            | "suspension"
            | "service_resume"
            | "rotation_due"
            | "vault_offboarding"
            | "check_in_paused";
        export type PaymentMethod =
            | "cash"
            | "ccp"
            | "baridimob"
            | "bank_transfer"
            | "other"
            | "historical";
        export type RenewalDeclineReason =
            | "price"
            | "not_needed"
            | "competitor"
            | "closing_business"
            | "unhappy"
            | "other";
        export type RenewalState = "notified" | "confirmed" | "declined";
        export type RevealDenial =
            | "not_configured"
            | "no_access"
            | "two_factor"
            | "password"
            | "reason"
            | "rate_limit"
            | "error";
        export type Role =
            "owner" | "finance" | "account_manager" | "technical";
        export type ServiceEndReason =
            | "canceled_by_client"
            | "not_renewed"
            | "non_payment"
            | "moved_to_competitor"
            | "replaced"
            | "project_completed"
            | "handed_over"
            | "other";
        export type ServiceKind =
            | "domain"
            | "hosting"
            | "email"
            | "website"
            | "web_app"
            | "android_app"
            | "ios_app"
            | "software"
            | "maintenance"
            | "seo_marketing"
            | "other";
        export type ServiceStatus =
            "pending" | "in_progress" | "active" | "suspended" | "ended";
        export type ServiceTransition =
            "start" | "activate" | "suspend" | "resume" | "end" | "reactivate";
    }
}
