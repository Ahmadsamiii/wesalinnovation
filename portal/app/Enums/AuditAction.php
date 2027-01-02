<?php

namespace App\Enums;

enum AuditAction: string
{
    case LoginSucceeded = 'login_succeeded';
    case LoginFailed = 'login_failed';
    case LoginLocked = 'login_locked';
    case TwoFactorFailed = 'two_factor_failed';
    case BackupCodeUsed = 'backup_code_used';
    case LoggedOut = 'logged_out';
    case SessionExpired = 'session_expired';
    case Invited = 'invited';
    case Activated = 'activated';
    case PasswordResetRequested = 'password_reset_requested';
    case PasswordChanged = 'password_changed';
    case TwoFactorEnabled = 'two_factor_enabled';
    case TwoFactorReset = 'two_factor_reset';
    case PasswordAccepted = 'password_accepted';
    case LoginRefused = 'login_refused';
    case LinkRejected = 'link_rejected';
    case RoleGranted = 'role_granted';
    case RoleRevoked = 'role_revoked';
    case RoleBackupSet = 'role_backup_set';
    case DepartmentSaved = 'department_saved';
    case MemberMoved = 'member_moved';
    case IntakeAccepted = 'intake_accepted';
    case IntakeRejected = 'intake_rejected';
    case ClientCreated = 'client_created';
    case OwnerStopped = 'owner_stopped';
    case MemberRestored = 'member_restored';
    case AccountSuspended = 'account_suspended';
    case AccountRestored = 'account_restored';
    case ContractTemplateSaved = 'contract_template_saved';
    case ContractTemplateAdded = 'contract_template_added';
    case MessagesPublished = 'messages_published';
    case MessagesRestored = 'messages_restored';
    case MessagesStopped = 'messages_stopped';
    case MessagesStarted = 'messages_started';
    case DutyFactsSaved = 'duty_facts_saved';
    case DutyRuleSaved = 'duty_rule_saved';
    case DutyRuleReviewed = 'duty_rule_reviewed';
    case DutyDone = 'duty_done';
    case DutyReopened = 'duty_reopened';
    case DutyEventAdded = 'duty_event_added';
    case DutyChecked = 'duty_checked';
    case SupportOpened = 'support_opened';
    case SupportReplied = 'support_replied';
    case SupportClosed = 'support_closed';
    case SupportReopened = 'support_reopened';
}
