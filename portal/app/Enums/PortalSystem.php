<?php

namespace App\Enums;

/**
 * أنظمة البوابة وأدوار كل نظام كما في الشاشات المعتمدة. الدور يتبع نظامًا واحدًا،
 * فلا تتداخل صلاحية نظامين. دور «المدير المباشر» لا يُمنح، بل يُشتق من إدارة القسم.
 */
enum PortalSystem: string
{
    case Attendance = 'attendance';
    case Projects = 'projects';
    case It = 'it';
    case Training = 'training';
    case Hr = 'hr';
    case Internship = 'internship';
    case Business = 'business';
    case Finance = 'finance';
    case Legal = 'legal';

    /** ما يملكه كل موظف في النظام دون منح، أو null إن كان النظام لأصحاب أدواره وحدهم. */
    public function baseRole(): ?string
    {
        return match ($this) {
            self::Attendance, self::Hr => 'employee',
            self::It, self::Legal => 'requester',
            self::Training => 'trainee',
            default => null,
        };
    }

    /**
     * ما يُمنح في هذا النظام، مرتبًا من الأوسع.
     *
     * @return list<string>
     */
    public function assignableRoles(): array
    {
        return match ($this) {
            self::Attendance => ['attendance_officer'],
            self::Projects => ['project_manager', 'member'],
            self::It => ['access_officer', 'technician'],
            self::Training => ['training_admin', 'trainer'],
            self::Hr => ['hr_officer', 'payroll'],
            self::Internship => ['coordinator', 'supervisor'],
            self::Business => ['sales_manager', 'consultant'],
            self::Finance => ['accountant'],
            self::Legal => ['general_manager', 'lawyer'],
        };
    }

    public function hasLineManagers(): bool
    {
        return $this === self::Attendance || $this === self::Hr;
    }
}
