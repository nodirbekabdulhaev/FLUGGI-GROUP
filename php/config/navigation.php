<?php

use App\Services\Finance\PartnerService;
use App\Services\Shoots\ShootAccess;
use App\Services\Smm\SmmAccess;
use App\Services\Vacancies\VacancyService;

/**
 * Левое меню (ТЗ §4). Подписи — lang/{uz,ru}/nav.json. any — пункт виден при любом из прав;
 * без any — любому вошедшему. Раздел с подпунктами виден, если виден хоть один подпункт.
 * count — [класс, метод] числа для бейджа у подпункта (показывается, если больше нуля).
 * Скрытие пункта — только удобство: доступ проверяется на сервере (perm:… у маршрутов).
 * Встречи, КП и договоры — без пунктов меню (по просьбе владельца): они в карточке клиента и сделки,
 * их адреса (/sales/meetings, /sales/proposals, /sales/contracts) работают по ссылкам.
 * «Воронка» (/sales/pipeline) — тоже без пункта меню (по просьбе владельца): лиды и сделки — на своих досках,
 * страница открывается по прямой ссылке.
 */
return [
    ['key' => 'dashboard', 'href' => '/dashboard', 'icon' => 'dashboard'],
    ['key' => 'sales', 'icon' => 'trending', 'children' => [
        ['key' => 'leads', 'href' => '/sales/leads', 'any' => ['lead.read']],
        ['key' => 'deals', 'href' => '/sales/deals', 'any' => ['deal.read']],
        ['key' => 'followUps', 'href' => '/sales/follow-ups', 'any' => ['client.read']],
    ]],
    ['key' => 'clients', 'href' => '/clients', 'icon' => 'briefcase', 'any' => ['client.read']],
    ['key' => 'inbox', 'href' => '/inbox', 'icon' => 'inbox', 'any' => ['lead.read']],
    ['key' => 'projects', 'icon' => 'folder', 'children' => [
        ['key' => 'projectsAll', 'href' => '/projects/all', 'any' => ['project.read']],
        ['key' => 'projectsActive', 'href' => '/projects/active', 'any' => ['project.read']],
        ['key' => 'projectsOverdue', 'href' => '/projects/overdue', 'any' => ['project.read']],
        ['key' => 'projectsCompleted', 'href' => '/projects/completed', 'any' => ['project.read']],
    ]],
    ['key' => 'tasks', 'href' => '/tasks', 'icon' => 'check-square', 'any' => ['task.read']],
    // SMM: право smm.read (исполнителю — SMM-специальность) или назначенные идеи видеографа — SmmAccess::allowed()
    ['key' => 'smm', 'href' => '/smm', 'icon' => 'video', 'gate' => [SmmAccess::class, 'allowed']],
    ['key' => 'todos', 'href' => '/todos', 'icon' => 'list'],
    // Календарь съёмок: CEO, проект-менеджеры, SMM и видеографы; count — предложения, ждущие подтверждения
    ['key' => 'shoots', 'href' => '/shoots', 'icon' => 'camera', 'gate' => [ShootAccess::class, 'allowed'], 'count' => [ShootAccess::class, 'pendingCount']],
    ['key' => 'team', 'icon' => 'users', 'children' => [
        ['key' => 'employees', 'href' => '/team/employees', 'any' => ['employee.read']],
        ['key' => 'managers', 'href' => '/team/managers', 'any' => ['employee.read']],
        ['key' => 'rops', 'href' => '/team/rop', 'any' => ['employee.read']],
        ['key' => 'executors', 'href' => '/team/executors', 'any' => ['employee.read']],
        ['key' => 'vacancies', 'href' => '/vacancies', 'any' => ['vacancy.read'], 'count' => [VacancyService::class, 'newCount']],
    ]],
    ['key' => 'finance', 'icon' => 'wallet', 'children' => [
        ['key' => 'revenue', 'href' => '/finance/revenue', 'any' => ['finance.read']],
        ['key' => 'payments', 'href' => '/finance/payments', 'any' => ['payment.read']],
        ['key' => 'expenses', 'href' => '/finance/expenses', 'any' => ['finance.read']],
        ['key' => 'incomes', 'href' => '/finance/incomes', 'any' => ['finance.company.read']],
        ['key' => 'profit', 'href' => '/finance/profit', 'any' => ['finance.read']],
        ['key' => 'commissions', 'href' => '/finance/commissions', 'any' => ['commission.read']],
        ['key' => 'payroll', 'href' => '/finance/payroll', 'any' => ['payroll.read']],
        // Доход партнёра — только партнёру (второму CEO) и CEO; count — заявки, ждущие решения CEO
        ['key' => 'partner', 'href' => '/finance/partner', 'gate' => [PartnerService::class, 'navAllowed'], 'count' => [PartnerService::class, 'pendingCount']],
    ]],
    ['key' => 'accounting', 'href' => '/accounting', 'icon' => 'calculator', 'any' => ['accounting.read']],
    ['key' => 'kpi', 'href' => '/kpi', 'icon' => 'target', 'any' => ['kpi.read']],
    ['key' => 'attendance', 'href' => '/attendance', 'icon' => 'calendar-check', 'any' => ['attendance.read']],
    ['key' => 'analytics', 'href' => '/analytics', 'icon' => 'chart', 'any' => ['analytics.read']],
    ['key' => 'notifications', 'href' => '/notifications', 'icon' => 'bell'],
    ['key' => 'settings', 'href' => '/settings', 'icon' => 'settings', 'any' => [
        'settings.manage', 'role.manage', 'employee.manage', 'audit.read', 'reference.manage',
        'commission_rule.manage', 'schedule.manage',
    ]],
];
