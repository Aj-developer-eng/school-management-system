import DashboardCard from '@/Components/Dashboard/DashboardCard';
import EnrollmentBarChart from '@/Components/Dashboard/EnrollmentBarChart';
import QuickAction from '@/Components/Dashboard/QuickAction';
import StatusDonutChart from '@/Components/Dashboard/StatusDonutChart';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { useAuth } from '@/utils/authorization';
import { formatDate, formatTimeRange } from '@/utils/format';
import { Download, ChevronRight, GraduationCap, MessageCircle, Sparkles, StickyNote } from 'lucide-react';
import { Link, router } from '@inertiajs/react';

const statusColors = {
    unpaid: 'bg-rose-50 text-rose-700 dark:bg-rose-500/10 dark:text-rose-300',
    partial: 'bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-300',
    paid: 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300',
    cancelled: 'bg-gray-100 text-gray-500 dark:bg-gray-700 dark:text-gray-400',
    pending: 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300',
    started: 'bg-indigo-50 text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300',
    completed: 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300',
    present: 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300',
    absent: 'bg-rose-50 text-rose-700 dark:bg-rose-500/10 dark:text-rose-300',
    not_applicable: 'bg-violet-50 text-violet-700 dark:bg-violet-500/10 dark:text-violet-300',
    late: 'bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-300',
    excused: 'bg-sky-50 text-sky-700 dark:bg-sky-500/10 dark:text-sky-400',
};

function formatRs(value) {
    return `Rs ${Number(value).toLocaleString(undefined, { minimumFractionDigits: 0, maximumFractionDigits: 0 })}`;
}

function SectionHeading({ children, action }) {
    return (
        <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
            <div className="flex items-center gap-2.5">
                <span className="h-5 w-1 rounded-full bg-gradient-to-b from-indigo-500 to-violet-500" aria-hidden="true" />
                <h3 className="text-sm font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                    {children}
                </h3>
            </div>
            {action}
        </div>
    );
}

const invoiceSegments = [
    { key: 'paid', label: 'Paid', ring: 'stroke-emerald-500', dot: 'bg-emerald-500', text: 'text-emerald-600 dark:text-emerald-300' },
    { key: 'partial', label: 'Partial', ring: 'stroke-amber-500', dot: 'bg-amber-500', text: 'text-amber-600 dark:text-amber-300' },
    { key: 'unpaid', label: 'Unpaid', ring: 'stroke-rose-500', dot: 'bg-rose-500', text: 'text-rose-600 dark:text-rose-300' },
    { key: 'cancelled', label: 'Cancelled', ring: 'stroke-gray-400', dot: 'bg-gray-400', text: 'text-gray-500 dark:text-gray-400' },
];

const WEEK_DAYS = [
    { value: 1, label: 'Monday', short: 'Mon' },
    { value: 2, label: 'Tuesday', short: 'Tue' },
    { value: 3, label: 'Wednesday', short: 'Wed' },
    { value: 4, label: 'Thursday', short: 'Thu' },
    { value: 5, label: 'Friday', short: 'Fri' },
    { value: 6, label: 'Saturday', short: 'Sat' },
    { value: 7, label: 'Sunday', short: 'Sun' },
];

const formatTime12 = (time) => {
    if (!time) return '';
    const [h, m] = time.split(':').map(Number);
    const suffix = h >= 12 ? 'PM' : 'AM';
    const hour = h % 12 || 12;
    return `${hour}:${String(m).padStart(2, '0')} ${suffix}`;
};

function StaffDashboard({ stats, quickActions, enrollmentsByClass, invoiceStats, invoiceReferences, timetable, unreadMessageCount = 0, recentConversations = [] }) {
    // Filter out deleted classes - only show active classes
    const activeEnrollmentsByClass = enrollmentsByClass?.filter((item) => item.schoolClass?.is_active !== false) || [];

    return (
        <>
            {quickActions.length > 0 && (
                <div className="animate-fade-in">
                    <SectionHeading>Quick Actions</SectionHeading>
                    <div className="grid grid-cols-2 gap-4 sm:grid-cols-4 lg:grid-cols-7">
                        {quickActions.map((action, index) => (
                            <QuickAction
                                key={action.label}
                                label={action.label}
                                routeName={action.route}
                                icon={action.icon}
                                delay={index * 60}
                            />
                        ))}
                    </div>
                </div>
            )}

            <div className="animate-fade-in">
                <SectionHeading>School Overview</SectionHeading>
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <DashboardCard title="Students" value={stats.students} subtitle="Active enrolled" color="indigo" delay={0} />
                    <DashboardCard title="Teachers" value={stats.teachers} subtitle="Teaching staff" color="emerald" delay={70} />
                    <DashboardCard title="Parents" value={stats.parents} subtitle="Registered guardians" color="amber" delay={140} />
                    <DashboardCard title="Classes" value={stats.classes} subtitle="Active classes" color="sky" delay={210} />
                </div>
            </div>

            <EnrollmentBarChart
                data={activeEnrollmentsByClass}
                title="Student Enrollments by Class"
                emptyMessage="No enrollments found for any class."
            />

            {/* Fee invoice status overview */}
            <div className="animate-fade-in">
                <SectionHeading
                    action={
                        <Link
                            href={route('fee-invoices.index')}
                            className="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:border-indigo-300 hover:text-indigo-600 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:hover:border-indigo-500/60 dark:hover:text-indigo-300"
                        >
                            View All Invoices
                        </Link>
                    }
                >
                    Fee Invoices Overview
                </SectionHeading>
                <div className="mb-4 grid grid-cols-1 gap-4 lg:grid-cols-5">
                    <div className="lg:col-span-2">
                        <StatusDonutChart
                            stats={invoiceStats}
                            title="Invoice Status"
                            segments={invoiceSegments}
                        />
                    </div>
                    <div className="grid grid-cols-2 content-center gap-4 lg:col-span-3">
                        <DashboardCard title="Paid" value={invoiceStats.paid} subtitle="Fully settled" color="emerald" delay={0} />
                        <DashboardCard title="Partial" value={invoiceStats.partial} subtitle="Partly paid" color="amber" delay={70} />
                        <DashboardCard title="Unpaid" value={invoiceStats.unpaid} subtitle="Outstanding" color="rose" delay={140} />
                        <DashboardCard title="Cancelled" value={invoiceStats.cancelled} subtitle="Voided" color="violet" delay={210} />
                    </div>
                </div>

                {/* Invoice references */}
                <div className="animate-fade-in overflow-hidden rounded-xl border border-gray-200 bg-white shadow-card dark:border-gray-700 dark:bg-gray-800">
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b border-gray-200 bg-gray-50/80 dark:border-gray-700 dark:bg-gray-700/40">
                                <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Reference</th>
                                <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Student</th>
                                <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Fee</th>
                                <th className="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Total</th>
                                <th className="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Balance</th>
                                <th className="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Status</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-gray-100 dark:divide-gray-700">
                            {invoiceReferences.length > 0 ? invoiceReferences.map((inv) => (
                                <tr key={inv.id} className="transition-colors hover:bg-indigo-50/40 dark:hover:bg-gray-700/30">
                                    <td className="px-4 py-3">
                                        <Link href={route('fee-invoices.show', inv.id)} className="font-medium text-indigo-600 transition-colors hover:text-indigo-700 dark:text-indigo-300 dark:hover:text-indigo-200">
                                            {inv.invoice_number}
                                        </Link>
                                    </td>
                                    <td className="px-4 py-3 text-gray-700 dark:text-gray-300">{inv.student?.user?.name ?? '—'}</td>
                                    <td className="px-4 py-3 text-gray-700 dark:text-gray-300">{inv.fee_structure?.name ?? '—'}</td>
                                    <td className="px-4 py-3 text-right text-gray-700 dark:text-gray-300">{formatRs(inv.total_amount)}</td>
                                    <td className="px-4 py-3 text-right font-semibold text-rose-600 dark:text-rose-400">{formatRs(inv.balance)}</td>
                                    <td className="px-4 py-3 text-center">
                                        <span className={`inline-block rounded-full px-2.5 py-1 text-[11px] font-semibold ${statusColors[inv.status] ?? statusColors.unpaid}`}>
                                            {inv.status}
                                        </span>
                                    </td>
                                </tr>
                            )) : (
                                <tr>
                                    <td colSpan={6} className="px-4 py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                                        No invoices found.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </div>

            {/* Weekly timetable */}
            <TimetableSection timetable={timetable} />

            {/* Staff messages — recent conversations across the school */}
            <div className="animate-fade-in">
                <SectionHeading
                    action={
                        <Link
                            href={route('staff.messages')}
                            className="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:border-indigo-300 hover:text-indigo-600 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:hover:border-indigo-500/60 dark:hover:text-indigo-300"
                        >
                            {unreadMessageCount > 0 ? (
                                <>
                                    <MessageCircle size={14} /> {unreadMessageCount} Unread
                                </>
                            ) : (
                                'View Messages'
                            )}
                        </Link>
                    }
                >
                    Recent Conversations
                </SectionHeading>
                <div className="animate-fade-in overflow-hidden rounded-xl border border-gray-200 bg-white shadow-card dark:border-gray-700 dark:bg-gray-800">
                    {recentConversations.length > 0 ? (
                        <div className="divide-y divide-gray-100 dark:divide-gray-700">
                            {recentConversations.map((conv) => (
                                <Link
                                    key={conv.teacher_id ? conv.teacher_id + '-' + conv.parent_id : conv.user_id}
                                    href={conv.teacher_id
                                        ? route('staff.messages.thread', { user: conv.teacher_id, parent: conv.parent_id })
                                        : route('staff.messages.thread', conv.user_id)}
                                    className="group flex items-center justify-between px-4 py-4 hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors"
                                >
                                    <div className="flex items-center gap-3 flex-1 min-w-0">
                                        <div className="flex-shrink-0">
                                            <div className="h-10 w-10 rounded-full bg-indigo-100 dark:bg-indigo-900/30 flex items-center justify-center text-indigo-600 dark:text-indigo-400 text-base font-medium">
                                                {conv.teacher_name?.charAt(0) ?? conv.user_name?.charAt(0) ?? '?'}
                                            </div>
                                        </div>
                                        <div className="min-w-0 flex-1">
                                            {conv.teacher_name ? (
                                                <>
                                                    <p className="text-sm font-medium text-gray-900 dark:text-gray-100 truncate">
                                                        {conv.teacher_name} (Teacher)
                                                    </p>
                                                    <p className="text-xs text-gray-500 dark:text-gray-400 truncate">
                                                        {conv.parent_name} (Parent)
                                                    </p>
                                                </>
                                            ) : (
                                                <>
                                                    <p className="text-sm font-medium text-gray-900 dark:text-gray-100 truncate">
                                                        {conv.user_name}
                                                    </p>
                                                    <p className="text-xs text-gray-500 dark:text-gray-400 truncate">
                                                        {conv.user_role}
                                                    </p>
                                                </>
                                            )}
                                            {conv.unread_count > 0 && (
                                                <span className="mt-1 inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-rose-100 text-rose-700 dark:bg-rose-900/30 dark:text-rose-300 text-[10px] font-semibold">
                                                    {conv.unread_count} new
                                                </span>
                                            )}
                                        </div>
                                    </div>
                                    <div className="flex-shrink-0 ml-4 hidden sm:block">
                                        {conv.last_message ? (
                                            <div className="text-right">
                                                <p className="text-sm text-gray-900 dark:text-gray-100 font-medium truncate max-w-[200px]">
                                                    {conv.last_message.is_mine ? 'You: ' : ''}{conv.last_message.body}
                                                </p>
                                                <p className="text-[10px] text-gray-400 dark:text-gray-500">
                                                    {formatDate(conv.last_message.created_at)}
                                                </p>
                                            </div>
                                        ) : (
                                            <p className="text-sm text-gray-400 dark:text-gray-500">No messages</p>
                                        )}
                                    </div>
                                    <ChevronRight size={14} className="text-gray-400 group-hover:text-indigo-500 ml-2 shrink-0" />
                                </Link>
                            ))}
                        </div>
                    ) : (
                        <div className="px-8 py-12 text-center">
                            <MessageCircle size={48} className="mx-auto mb-4 text-gray-300 dark:text-gray-600" />
                            <h3 className="text-lg font-medium text-gray-900 dark:text-gray-100">No conversations yet</h3>
                            <p className="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                No parent-teacher conversations have been started yet.
                            </p>
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}

function TimetableSection({ timetable }) {
    const { can } = useAuth();

    const byDay = {};
    (timetable ?? []).forEach((entry) => {
        const dayValue = entry.day ?? 0;
        (byDay[dayValue] ??= []).push(entry);
    });
    const days = [
        { value: 0, label: 'Unscheduled' },
        ...WEEK_DAYS,
    ].filter((d) => byDay[d.value]?.length);

    return (
        <div className="animate-fade-in">
            <SectionHeading
               
            >
                Weekly Timetable
            </SectionHeading>
            {days.length === 0 ? (
                <div className="rounded-xl border border-dashed border-gray-300 bg-white px-4 py-10 text-center dark:border-gray-700 dark:bg-gray-800">
                    <p className="text-sm font-medium text-gray-600 dark:text-gray-300">No timetable scheduled yet.</p>
                    <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        Create teacher assignments to build the weekly timetable.
                    </p>
                </div>
            ) : (
            <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                {days.map((day, dayIndex) => (
                    <div
                        key={day.value}
                        className="animate-rise overflow-hidden rounded-xl border border-gray-200 bg-white shadow-card dark:border-gray-700 dark:bg-gray-800"
                        style={{ animationDelay: `${dayIndex * 60}ms` }}
                    >
                        <div className="flex items-center justify-between border-b border-gray-100 bg-gray-50/80 px-4 py-2.5 dark:border-gray-700/60 dark:bg-gray-700/40">
                            <span className="text-sm font-semibold text-gray-900 dark:text-gray-100">{day.label}</span>
                            <span className="rounded-full bg-indigo-50 px-2 py-0.5 text-[11px] font-medium text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300">
                                {byDay[day.value].length} class{byDay[day.value].length !== 1 ? 'es' : ''}
                            </span>
                        </div>
                        <ul className="max-h-72 divide-y divide-gray-100 overflow-y-auto overscroll-contain dark:divide-gray-700/60">
                            {byDay[day.value].map((entry) => (
                                <li key={entry.key ?? entry.id} className="flex items-start gap-3 px-4 py-3">
                                    <div className="w-16 shrink-0 rounded-md bg-gray-50 px-1.5 py-1 text-center dark:bg-gray-700/50">
                                        <p className="text-[11px] font-semibold text-gray-700 dark:text-gray-200">
                                            {entry.start_time ? formatTime12(entry.start_time) : '—'}
                                        </p>
                                        <p className="text-[10px] text-gray-400 dark:text-gray-500">
                                            {entry.end_time ? formatTime12(entry.end_time) : ''}
                                        </p>
                                    </div>
                                    <div className="min-w-0">
                                        <p className="truncate text-sm font-medium text-gray-900 dark:text-gray-100">
                                            {entry.class ?? entry.school_class?.name ?? '—'}
                                        </p>
                                        <p className="truncate text-xs text-gray-500 dark:text-gray-400">
                                            {' · '}
                                            {entry.teacher?.user?.name ?? entry.teacher ?? '—'}
                                        </p>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </div>
                ))}
                </div>
            )}
        </div>
    );
}

function ParentDashboard({ children, invoices, feeSummary, todayAttendance, testResults, recentClassNotes = [], timetable, unreadMessageCount = 0, recentConversations = [] }) {
    const { can } = useAuth();

    return (
        <>
            {/* Quick action */}
            <div className="animate-fade-in flex items-center justify-end">
                <Link
                    href={route('special-requests.create')}
                    className="inline-flex items-center gap-2 rounded-lg bg-gradient-to-r from-indigo-600 to-violet-600 px-4 py-2 text-sm font-semibold text-white shadow-lg shadow-indigo-500/25 transition-all duration-200 hover:-translate-y-0.5 hover:from-indigo-500 hover:to-violet-500 hover:shadow-indigo-500/40"
                >
                    New Special Request
                </Link>
            </div>

            {/* Latest class notes ticker */}
            {can('classes.view-notes') && recentClassNotes.length > 0 && (
                <div className="animate-fade-in overflow-hidden">
                    <div className="flex items-center gap-2 mb-2">
                        <StickyNote className="h-5 w-5 text-indigo-600 dark:text-indigo-400" />
                        <h3 className="text-base font-semibold text-gray-900 dark:text-gray-100 tracking-tight">
                            Latest Class Notes
                        </h3>
                    </div>
                    <div
                        className="relative overflow-hidden rounded-xl border border-gray-200 bg-white shadow-card dark:border-gray-700 dark:bg-gray-800"
                        role="marquee"
                        aria-label="Latest class notes for your children's classes"
                    >
                        <div className="absolute inset-y-0 left-0 w-4 bg-gradient-to-r from-white via-transparent to-transparent dark:from-gray-800 dark:via-transparent dark:to-gray-800 pointer-events-none" aria-hidden="true" />
                        <div className="absolute inset-y-0 right-0 w-4 bg-gradient-to-l from-white via-transparent to-transparent dark:from-gray-800 dark:via-transparent dark:to-gray-800 pointer-events-none" aria-hidden="true" />
                        <div className="relative h-12 overflow-hidden">
                            <div className="absolute flex items-center gap-6 animate-marquee will-change-transform">
                                {recentClassNotes.map((note) => (
                                    <div
                                        key={note.id}
                                        className="flex items-center gap-3 shrink-0 whitespace-nowrap px-4 py-2"
                                    >
                                        <span className="inline-flex items-center gap-1 rounded-md bg-indigo-100 px-2 py-0.5 text-xs font-semibold text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800">
                                            <StickyNote className="h-3 w-3" />
                                            {note.class_name}
                                        </span>
                                        <span className="w-px h-4 bg-gray-200 dark:bg-gray-700" aria-hidden="true" />
                                        <span className="text-sm text-gray-800 dark:text-gray-200 font-medium" title={note.body}>
                                            {note.body}
                                        </span>
                                        <span className="w-px h-4 bg-gray-200 dark:bg-gray-700" aria-hidden="true" />
                                        <span className="text-xs text-gray-500 dark:text-gray-500">
                                            {formatDate(note.created_at)}
                                        </span>
                                    </div>
                                ))}
                                {/* Duplicated for a seamless loop */}
                                {recentClassNotes.map((note) => (
                                    <div
                                        key={`${note.id}-loop`}
                                        className="flex items-center gap-3 shrink-0 whitespace-nowrap px-4 py-2"
                                    >
                                        <span className="inline-flex items-center gap-1 rounded-md bg-indigo-100 px-2 py-0.5 text-xs font-semibold text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800">
                                            <StickyNote className="h-3 w-3" />
                                            {note.class_name}
                                        </span>
                                        <span className="w-px h-4 bg-gray-200 dark:bg-gray-700" aria-hidden="true" />
                                        <span className="text-sm text-gray-800 dark:text-gray-200 font-medium" title={note.body}>
                                            {note.body}
                                        </span>
                                        <span className="w-px h-4 bg-gray-200 dark:bg-gray-700" aria-hidden="true" />
                                        <span className="text-xs text-gray-500 dark:text-gray-500">
                                            {formatDate(note.created_at)}
                                        </span>
                                    </div>
                                ))}
                            </div>
                        </div>
                        <div className="flex justify-end px-4 py-2">
                            <Link
                                href={route('class-notes.index')}
                                className="text-sm font-semibold text-indigo-600 hover:text-indigo-700 dark:text-indigo-400 dark:hover:text-indigo-300"
                            >
                                View all class notes →
                            </Link>
                        </div>
                    </div>
                </div>
            )}

            {/* Fee summary cards */}
            <div className="animate-fade-in">
                <SectionHeading>Fee Summary</SectionHeading>
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <DashboardCard title="Total Invoiced" value={formatRs(feeSummary.total_invoiced)} subtitle="All children" color="indigo" delay={0} />
                    <DashboardCard title="Total Paid" value={formatRs(feeSummary.total_paid)} subtitle="Payments received" color="emerald" delay={70} />
                    <DashboardCard title="Outstanding" value={formatRs(feeSummary.total_outstanding)} subtitle="Amount due" color="rose" delay={140} />
                    <DashboardCard title="Pending Invoices" value={feeSummary.unpaid_count} subtitle="Unpaid / partial" color="amber" delay={210} />
                </div>
            </div>

            {/* Messages */}
            <div className="animate-fade-in">
                <SectionHeading
                    action={
                        <Link
                            href={route('parent.messages')}
                            className="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:border-indigo-300 hover:text-indigo-600 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:hover:border-indigo-500/60 dark:hover:text-indigo-300"
                        >
                            {unreadMessageCount > 0 ? (
                                <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-rose-600 text-xs font-semibold text-white">
                                    <MessageCircle size={12} /> {unreadMessageCount} Unread
                                </span>
                            ) : (
                                'View Messages'
                            )}
                        </Link>
                    }
                >
                    Messages
                </SectionHeading>
                <div className="animate-fade-in overflow-hidden rounded-xl border border-gray-200 bg-white shadow-card dark:border-gray-700 dark:bg-gray-800">
                    {recentConversations.length > 0 ? (
                        <div className="divide-y divide-gray-100 dark:divide-gray-700">
                            {recentConversations.map((conv) => (
                                <Link
                                    key={conv.teacher_id}
                                    href={route('parent.messages.teacher', conv.teacher_id)}
                                    className="block px-4 py-3 hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors"
                                >
                                    <div className="flex items-center justify-between">
                                        <div className="flex items-center gap-3">
                                            <div className="flex-shrink-0">
                                                <div className="h-8 w-8 rounded-full bg-indigo-100 dark:bg-indigo-900/30 flex items-center justify-center text-indigo-600 dark:text-indigo-400 text-sm font-medium">
                                                    {conv.teacher_name?.charAt(0) ?? '?'}
                                                </div>
                                            </div>
                                            <div className="min-w-0 flex-1">
                                                <p className="text-sm font-medium text-gray-900 dark:text-gray-100 truncate">
                                                    {conv.teacher_name}
                                                </p>
                                                {conv.child && (
                                                    <p className="text-xs text-gray-500 dark:text-gray-400 truncate">
                                                        {conv.child.name} • {conv.child.admission_number ?? ''}
                                                    </p>
                                                )}
                                                {conv.unread_count > 0 && (
                                                    <span className="inline-flex items-center gap-1 mt-1 px-2 py-0.5 rounded-full bg-rose-100 text-rose-700 dark:bg-rose-900/30 dark:text-rose-300 text-[10px] font-semibold">
                                        {conv.unread_count} new
                                                    </span>
                                                )}
                                            </div>
                                        </div>
                                        <div className="text-right hidden sm:block">
                                            {conv.last_message ? (
                                                <>
                                                    <p className="text-xs text-gray-500 dark:text-gray-400 truncate max-w-[200px]">
                                                        {conv.last_message.body}
                                                    </p>
                                                    <p className="text-[10px] text-gray-400 dark:text-gray-500">
                                                        {new Date(conv.last_message.created_at).toLocaleDateString(undefined, { month: 'short', day: 'numeric' })}
                                                    </p>
                                                </>
                                            ) : (
                                                <p className="text-xs text-gray-400 dark:text-gray-500">No messages yet</p>
                                            )}
                                        </div>
                                    </div>
                                </Link>
                            ))}
                        </div>
                    ) : (
                        <div className="px-4 py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                            No messages yet.
                        </div>
                    )}
                </div>
            </div>

            {/* Today's attendance */}
            {can('attendances.view') && (
            <div className="animate-fade-in">
                <SectionHeading
                    
                >
                    Today&apos;s Attendance
                </SectionHeading>
                <div className="animate-fade-in overflow-hidden rounded-xl border border-gray-200 bg-white shadow-card dark:border-gray-700 dark:bg-gray-800">
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b border-gray-200 bg-gray-50/80 dark:border-gray-700 dark:bg-gray-700/40">
                                <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Child</th>
                                <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Class</th>
                                <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Teacher</th>
                                <th className="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Status</th>
                                <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Remarks</th>
                            </tr>
                        </thead>
                        <tbody>
                            {todayAttendance.length > 0 ? todayAttendance.map((r) => (
                                <tr key={r.id} className="border-b border-gray-100 transition-colors last:border-0 hover:bg-indigo-50/40 dark:border-gray-700/50 dark:hover:bg-gray-700/30">
                                    <td className="px-4 py-3 font-medium text-gray-900 dark:text-gray-100">
                                        {r.student?.user?.name ?? '—'}
                                    </td>
                                    <td className="px-4 py-3 text-gray-700 dark:text-gray-300">
                                        {r.school_class?.name ?? '—'}
                                    </td>
                                    <td className="px-4 py-3 text-gray-700 dark:text-gray-300">
                                        {r.assignment?.teacher?.user?.name ?? '—'}
                                    </td>
                                    <td className="px-4 py-3 text-center">
                                        <span className={`inline-block rounded-full px-2.5 py-1 text-[11px] font-semibold ${statusColors[r.status] ?? statusColors.present}`}>
                                            {r.status}
                                        </span>
                                    </td>
                                    <td className="px-4 py-3 text-gray-500 dark:text-gray-400">
                                        {r.remarks ?? '—'}
                                    </td>
                                </tr>
                            )) : (
                                <tr>
                                    <td colSpan={6} className="px-4 py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                                        No attendance recorded for today ({formatDate(new Date())}).
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
            )}

            {/* Published test results */}
            <div className="animate-fade-in">
                <SectionHeading
                    action={
                        <Link
                            href={route('tests.index')}
                            className="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:border-indigo-300 hover:text-indigo-600 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:hover:border-indigo-500/60 dark:hover:text-indigo-300"
                        >
                            All Tests
                        </Link>
                    }
                >
                    Recent Test Results
                </SectionHeading>
                <div className="animate-fade-in overflow-hidden rounded-xl border border-gray-200 bg-white shadow-card dark:border-gray-700 dark:bg-gray-800">
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b border-gray-200 bg-gray-50/80 dark:border-gray-700 dark:bg-gray-700/40">
                                <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Child</th>
                                <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Test</th>
                                <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Class</th>
                                <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Date</th>
                                <th className="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Result</th>
                                <th className="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Grade</th>
                            </tr>
                        </thead>
                        <tbody>
                            {testResults.length > 0 ? testResults.map((result) => (
                                <tr key={result.id} className="border-b border-gray-100 transition-colors last:border-0 hover:bg-indigo-50/40 dark:border-gray-700/50 dark:hover:bg-gray-700/30">
                                    <td className="px-4 py-3 font-medium text-gray-900 dark:text-gray-100">
                                        {result.student ?? '—'}
                                    </td>
                                    <td className="px-4 py-3">
                                        <Link
                                            href={route('tests.show', result.test_id)}
                                            className="font-medium text-indigo-600 transition-colors hover:text-indigo-700 dark:text-indigo-300 dark:hover:text-indigo-200"
                                        >
                                            {result.test_title ?? '—'}
                                        </Link>
                                    </td>
                                    <td className="px-4 py-3 text-gray-700 dark:text-gray-300">{result.school_class ?? '—'}</td>
                                    <td className="px-4 py-3 text-gray-500 dark:text-gray-400">{formatDate(result.test_date)}</td>
                                    <td className="px-4 py-3 text-center">
                                        {result.is_not_applicable ? (
                                            <span className={`inline-block rounded-full px-2.5 py-1 text-[11px] font-semibold ${statusColors.not_applicable}`}>
                                                Not Applicable
                                            </span>
                                        ) : result.is_absent ? (
                                            <span className={`inline-block rounded-full px-2.5 py-1 text-[11px] font-semibold ${statusColors.absent}`}>
                                                Absent
                                            </span>
                                        ) : (
                                            <span className="font-medium text-gray-700 dark:text-gray-300">
                                                {result.marks_obtained ?? '—'} / {result.total_marks ?? '—'}
                                            </span>
                                        )}
                                    </td>
                                    <td className="px-4 py-3 text-center font-medium text-gray-700 dark:text-gray-300">
                                        {result.is_not_applicable || result.is_absent ? '—' : (result.grade ?? '—')}
                                    </td>
                                </tr>
                            )) : (
                                <tr>
                                    <td colSpan={5} className="px-4 py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                                        No published test results yet.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </div>

            <div className="animate-fade-in">
                <SectionHeading>My Children</SectionHeading>
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    {children.length > 0 ? children.map((child, index) => {
                        const childEnrollments = child.enrollments ?? [];
                        const classNames = [
                            ...new Set(childEnrollments.map((e) => e.school_class?.name).filter(Boolean)),
                        ].join(', ');
                        const sessionNames = [
                            ...new Set(childEnrollments.map((e) => e.academic_session?.name).filter(Boolean)),
                        ].join(', ');
                        return (
                            <div
                                key={child.id}
                                className="group animate-rise rounded-xl border border-gray-200 bg-white p-5 shadow-card transition-all duration-300 hover:-translate-y-1 hover:shadow-card-hover dark:border-gray-700 dark:bg-gray-800 dark:hover:border-gray-600"
                                style={{ animationDelay: `${index * 80}ms` }}
                            >
                                <div className="flex items-center gap-3">
                                    <span className="flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br from-indigo-500 to-violet-500 text-sm font-semibold text-white shadow-md shadow-indigo-500/25 transition-transform duration-300 group-hover:scale-110">
                                        {child.user?.name?.charAt(0)?.toUpperCase()}
                                    </span>
                                    <div>
                                        <p className="font-semibold text-gray-900 dark:text-gray-100">{child.user?.name}</p>
                                        <p className="text-xs text-gray-500 dark:text-gray-400">
                                            Admission #: {child.admission_number}
                                        </p>
                                    </div>
                                </div>
                                <div className="mt-4 space-y-2.5 border-t border-gray-100 pt-3 text-sm dark:border-gray-700/60">
                                    <div className="flex justify-between">
                                        <span className="text-gray-500 dark:text-gray-400">Class</span>
                                        <span className="font-medium text-gray-700 dark:text-gray-300 ml-1">
                                            {classNames || 'Not enrolled'}
                                        </span>
                                    </div>
                                    {/* <div className="flex justify-between">
                                        <span className="text-gray-500 dark:text-gray-400">Session</span>
                                        <span className="font-medium text-gray-700 dark:text-gray-300">
                                            {sessionNames || '—'}
                                        </span>
                                    </div> */}
                                    <div className="flex justify-between">
                                        <span className="text-gray-500 dark:text-gray-400">Status</span>
                                        <span className="inline-flex items-center gap-1.5 font-medium text-emerald-600 dark:text-emerald-400">
                                            <span className="h-1.5 w-1.5 rounded-full bg-emerald-500" aria-hidden="true" />
                                            Active
                                        </span>
                                    </div>
                                </div>
                            </div>
                        );
                    }) : (
                        <p className="col-span-full text-sm text-gray-500 dark:text-gray-400">
                            No children linked to your account.
                        </p>
                    )}
                </div>
            </div>

            {/* Recent invoices */}
            <div className="animate-fade-in">
                <SectionHeading>Recent Invoices</SectionHeading>
                <div className="animate-fade-in overflow-hidden rounded-xl border border-gray-200 bg-white shadow-card dark:border-gray-700 dark:bg-gray-800">
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b border-gray-200 bg-gray-50/80 dark:border-gray-700 dark:bg-gray-700/40">
                                <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Issue Date</th>
                                <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Invoice #</th>
                                <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Fee</th>
                                <th className="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Total</th>
                                <th className="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Balance</th>
                                <th className="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Status</th>
                                <th className="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">PDF</th>
                            </tr>
                        </thead>
                        <tbody>
                            {invoices.length > 0 ? invoices.map((inv) => (
                                <tr key={inv.id} className="border-b border-gray-100 transition-colors last:border-0 hover:bg-indigo-50/40 dark:border-gray-700/50 dark:hover:bg-gray-700/30">
                                    <td className="px-4 py-3 text-gray-700 dark:text-gray-300">{inv.issue_date ? formatDate(inv.issue_date) : '—'}</td>
                                    <td className="px-4 py-3">
                                        <Link href={route('fee-invoices.show', inv.id)} className="font-medium text-indigo-600 transition-colors hover:text-indigo-700 dark:text-indigo-300 dark:hover:text-indigo-200">
                                            {inv.invoice_number}
                                        </Link>
                                    </td>
                                    <td className="px-4 py-3 text-gray-700 dark:text-gray-300">{inv.fee_structure?.name ?? '—'}</td>
                                    <td className="px-4 py-3 text-right text-gray-700 dark:text-gray-300">{formatRs(inv.total_amount)}</td>
                                    <td className="px-4 py-3 text-right font-semibold text-rose-600 dark:text-rose-400">{formatRs(inv.balance)}</td>
                                    <td className="px-4 py-3 text-center">
                                        <span className={`inline-block rounded-full px-2.5 py-1 text-[11px] font-semibold ${statusColors[inv.status] ?? statusColors.unpaid}`}>
                                            {inv.status}
                                        </span>
                                    </td>
                                    <td className="px-4 py-3 text-center">
                                        <a
                                            href={route('fee-invoices.pdf', inv.id)}
                                            title="Download invoice PDF"
                                            className="inline-flex items-center gap-1 rounded-md bg-indigo-50 px-2 py-1 text-xs font-medium text-indigo-700 transition-colors hover:bg-indigo-100 dark:bg-indigo-500/10 dark:text-indigo-300 dark:hover:bg-indigo-500/20"
                                        >
                                            <Download size={14} />
                                            PDF
                                        </a>
                                    </td>
                                </tr>
                            )) : (
                                <tr>
                                    <td colSpan={6} className="px-4 py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                                        No invoices found.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </div>

            <TimetableSection timetable={timetable} />
        </>
    );
}

function StudentDashboard({ enrollments, invoices, student, timetable }) {
    const classNames = [
        ...new Set((enrollments ?? []).map((e) => e.school_class?.name).filter(Boolean)),
    ].join(', ');
    const sessionNames = [
        ...new Set((enrollments ?? []).map((e) => e.academic_session?.name).filter(Boolean)),
    ].join(', ');

    return (
        <>
            {/* Enrollment info */}
            <div className="animate-fade-in">
                <SectionHeading>My Enrollment</SectionHeading>
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <DashboardCard title="Admission #" value={student?.admission_number ?? '—'} subtitle="Your ID" color="indigo" delay={0} />
                    <DashboardCard title="Class" value={classNames || '—'} subtitle="Current class" color="emerald" delay={70} />
                    <DashboardCard title="Session" value={sessionNames || '—'} subtitle="Current session" color="sky" delay={140} />
                </div>
            </div>

            {/* Recent invoices */}
            <div className="animate-fade-in">
                <SectionHeading>My Recent Invoices</SectionHeading>
                <div className="animate-fade-in overflow-hidden rounded-xl border border-gray-200 bg-white shadow-card dark:border-gray-700 dark:bg-gray-800">
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b border-gray-200 bg-gray-50/80 dark:border-gray-700 dark:bg-gray-700/40">
                                <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Invoice #</th>
                                <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Fee</th>
                                <th className="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Total</th>
                                <th className="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Balance</th>
                                <th className="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Status</th>
                                <th className="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">PDF</th>
                            </tr>
                        </thead>
                        <tbody>
                            {invoices.length > 0 ? invoices.map((inv) => (
                                <tr key={inv.id} className="border-b border-gray-100 transition-colors last:border-0 hover:bg-indigo-50/40 dark:border-gray-700/50 dark:hover:bg-gray-700/30">
                                    <td className="px-4 py-3">
                                        <Link href={route('fee-invoices.show', inv.id)} className="font-medium text-indigo-600 transition-colors hover:text-indigo-700 dark:text-indigo-300 dark:hover:text-indigo-200">
                                            {inv.invoice_number}
                                        </Link>
                                    </td>
                                    <td className="px-4 py-3 text-gray-700 dark:text-gray-300">{inv.fee_structure?.name ?? '—'}</td>
                                    <td className="px-4 py-3 text-right text-gray-700 dark:text-gray-300">{formatRs(inv.total_amount)}</td>
                                    <td className="px-4 py-3 text-right font-semibold text-rose-600 dark:text-rose-400">{formatRs(inv.balance)}</td>
                                    <td className="px-4 py-3 text-center">
                                        <span className={`inline-block rounded-full px-2.5 py-1 text-[11px] font-semibold ${statusColors[inv.status] ?? statusColors.unpaid}`}>
                                            {inv.status}
                                        </span>
                                    </td>
                                    <td className="px-4 py-3 text-center">
                                        <a
                                            href={route('fee-invoices.pdf', inv.id)}
                                            title="Download invoice PDF"
                                            className="inline-flex items-center gap-1 rounded-md bg-indigo-50 px-2 py-1 text-xs font-medium text-indigo-700 transition-colors hover:bg-indigo-100 dark:bg-indigo-500/10 dark:text-indigo-300 dark:hover:bg-indigo-500/20"
                                        >
                                            <Download size={14} />
                                            PDF
                                        </a>
                                    </td>
                                </tr>
                            )) : (
                                <tr>
                                    <td colSpan={6} className="px-4 py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                                        No invoices found.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </div>

            <TimetableSection timetable={timetable} />
        </>
    );
}

function TeacherDashboard({ assignments, assignmentStats, teacher, timetable }) {
    const { can } = useAuth();

    return (
        <>
            {/* Quick action */}
            {can('attendances.view') && (
                <div className="animate-fade-in flex items-center justify-end">
                    <Link
                        href={route('attendance.index')}
                        className="inline-flex items-center gap-2 rounded-lg bg-gradient-to-r from-indigo-600 to-violet-600 px-4 py-2 text-sm font-semibold text-white shadow-lg shadow-indigo-500/25 transition-all duration-200 hover:-translate-y-0.5 hover:from-indigo-500 hover:to-violet-500 hover:shadow-indigo-500/40"
                    >
                        Record Attendance
                    </Link>
                </div>
            )}

            {/* Assignment stats */}
            <div className="animate-fade-in">
                <SectionHeading>My Assignments</SectionHeading>
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <DashboardCard title="Total" value={assignmentStats.total_assignments} subtitle="Assigned classes" color="indigo" delay={0} />
                    <DashboardCard title="Pending" value={assignmentStats.pending} subtitle="Not started yet" color="amber" delay={70} />
                    <DashboardCard title="Started" value={assignmentStats.started} subtitle="In progress" color="sky" delay={140} />
                    <DashboardCard title="Completed" value={assignmentStats.completed} subtitle="Finished" color="emerald" delay={210} />
                </div>
            </div>

            {/* Assignments table */}
            <div className="animate-fade-in">
                <SectionHeading>Class Assignments</SectionHeading>
                <div className="animate-fade-in overflow-hidden rounded-xl border border-gray-200 bg-white shadow-card dark:border-gray-700 dark:bg-gray-800">
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b border-gray-200 bg-gray-50/80 dark:border-gray-700 dark:bg-gray-700/40">
                                <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Class</th>
                                <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Time</th>
                                <th className="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Status</th>
                                <th className="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            {assignments.length > 0 ? assignments.map((a) => (
                                <tr key={a.id} className="border-b border-gray-100 transition-colors last:border-0 hover:bg-indigo-50/40 dark:border-gray-700/50 dark:hover:bg-gray-700/30">
                                    <td className="px-4 py-3 font-medium text-gray-900 dark:text-gray-100">
                                        {a.schoolClass ? (
                                            <Link
                                                href={route('classes.show', a.schoolClass.id)}
                                                className="font-medium text-indigo-600 transition-colors hover:text-indigo-700 dark:text-indigo-300 dark:hover:text-indigo-200"
                                            >
                                                {a.schoolClass.name ?? '—'}
                                            </Link>
                                        ) : (
                                            <span className="text-gray-500">—</span>
                                        )}
                                    </td>
                                    <td className="px-4 py-3 text-gray-700 dark:text-gray-300">
                                        {formatTimeRange(a.start_time, a.end_time)}
                                    </td>
                                    <td className="px-4 py-3 text-center">
                                        <span className={`inline-block rounded-full px-2.5 py-1 text-[11px] font-semibold ${statusColors[a.status] ?? statusColors.pending}`}>
                                            {a.status}
                                        </span>
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        {a.status === 'pending' && (
                                            <button
                                                onClick={() => router.patch(route('dashboard.assignments.start', a.id))}
                                                className="rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-medium text-white transition-all duration-200 hover:bg-indigo-500 hover:shadow-md hover:shadow-indigo-500/30"
                                            >
                                                Mark Started
                                            </button>
                                        )}
                                        {a.status === 'started' && (
                                            <div className="flex items-center justify-end gap-2">
                                                <button
                                                    onClick={() => router.patch(route('dashboard.assignments.complete', a.id))}
                                                    className="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-medium text-white transition-all duration-200 hover:bg-emerald-500 hover:shadow-md hover:shadow-emerald-500/30"
                                                >
                                                    Mark Completed
                                                </button>
                                                <button
                                                    onClick={() => router.patch(route('dashboard.assignments.reset', a.id))}
                                                    className="rounded-lg border border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-600 transition-colors duration-200 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-700"
                                                >
                                                    Reset
                                                </button>
                                            </div>
                                        )}
                                        {a.status === 'completed' && (
                                            <div className="flex items-center justify-end gap-2">
                                                <span className="text-xs text-gray-400">Done</span>
                                                <button
                                                    onClick={() => router.patch(route('dashboard.assignments.reset', a.id))}
                                                    className="rounded-lg border border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-600 transition-colors duration-200 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-700"
                                                >
                                                    Reset
                                                </button>
                                            </div>
                                        )}
                                    </td>
                                </tr>
                            )) : (
                                <tr>
                                    <td colSpan={6} className="px-4 py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                                        No class assignments for this session.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </div>

            <TimetableSection timetable={timetable} />
        </>
    );
}

export default function Dashboard(props) {
    const { user, roles, can } = useAuth();
    const {
        dashboardType,
        stats,
        quickActions,
        enrollmentsByClass,
        children,
        invoices,
        feeSummary,
        enrollments,
        student,
        assignments,
        assignmentStats,
        teacher,
        todayAttendance,
        testResults,
        recentClassNotes,
        unreadMessageCount,
        recentConversations,
    } = props;

    const hour = new Date().getHours();
    const greeting = hour < 12 ? 'Good morning' : hour < 17 ? 'Good afternoon' : 'Good evening';

    return (
        <AuthenticatedLayout
            title="Dashboard"
            breadcrumbs={[{ label: 'Dashboard' }]}
            actions={
                can('backups.download') ? (
                    <a
                        href={route('backups.download')}
                        className="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 transition-colors hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700"
                    >
                        <Download size={16} />
                        Backup Database
                    </a>
                ) : null
            }
        >
            <div className="space-y-6">
                {/* Welcome banner */}
                <div className="animate-rise relative overflow-hidden rounded-2xl bg-gradient-to-br from-navy via-indigo-950 to-navy p-6 shadow-hero sm:p-8">
                    <div className="pointer-events-none absolute -right-20 -top-24 h-64 w-64 rounded-full bg-indigo-500/20 blur-3xl" aria-hidden="true" />
                    <div className="pointer-events-none absolute -bottom-28 -left-12 h-56 w-56 rounded-full bg-violet-500/20 blur-3xl" aria-hidden="true" />
                    <div
                        className="pointer-events-none absolute inset-0 opacity-[0.12]"
                        style={{ backgroundImage: 'radial-gradient(rgba(255, 255, 255, 0.35) 1px, transparent 1px)', backgroundSize: '22px 22px' }}
                        aria-hidden="true"
                    />
                    <GraduationCap
                        className="pointer-events-none absolute -bottom-5 right-4 h-32 w-32 text-white/[0.05]"
                        strokeWidth={1.25}
                        aria-hidden="true"
                    />
                    <span className="absolute inset-y-0 left-0 w-1 bg-gradient-to-b from-gold via-amber-400/70 to-transparent" aria-hidden="true" />

                    <div className="relative flex flex-col gap-5 lg:flex-row lg:items-center lg:justify-between">
                        <div>
                            <span
                                className="animate-fade-in inline-flex items-center gap-1.5 rounded-full border border-white/10 bg-white/10 px-3 py-1 text-[11px] font-semibold uppercase tracking-wider text-gold backdrop-blur-sm"
                                style={{ animationDelay: '150ms' }}
                            >
                                <Sparkles size={12} aria-hidden="true" />
                                {greeting}
                            </span>
                            <h2
                                className="animate-fade-in mt-3 text-2xl font-bold tracking-tight text-white sm:text-3xl"
                                style={{ animationDelay: '250ms' }}
                            >
                                Welcome back,{' '}
                                <span className="bg-gradient-to-r from-amber-200 via-gold to-amber-200 bg-clip-text text-transparent">
                                    {user?.name}
                                </span>
                            </h2>
                            <p className="animate-fade-in mt-2 text-sm text-indigo-200/80" style={{ animationDelay: '350ms' }}>
                                You are signed in as {roles.join(', ') || 'a user'}.
                            </p>
                        </div>

                    </div>
                </div>

                {dashboardType === 'parent' && (
                    <ParentDashboard
                        children={children ?? []}
                        invoices={invoices ?? []}
                        feeSummary={feeSummary}
                        todayAttendance={todayAttendance ?? []}
                        testResults={testResults ?? []}
                        recentClassNotes={recentClassNotes ?? []}
                        timetable={props.timetable ?? []}
                        unreadMessageCount={unreadMessageCount ?? 0}
                        recentConversations={recentConversations ?? []}
                    />
                )}

                {dashboardType === 'student' && (
                    <StudentDashboard
                        enrollments={enrollments ?? []}
                        invoices={invoices ?? []}
                        student={student}
                        timetable={props.timetable ?? []}
                    />
                )}

                {dashboardType === 'teacher' && (
                    <TeacherDashboard
                        assignments={assignments ?? []}
                        assignmentStats={assignmentStats}
                        teacher={teacher}
                        timetable={props.timetable ?? []}
                    />
                )}

                {dashboardType === 'staff' && (
                    <StaffDashboard
                        stats={stats}
                        quickActions={quickActions ?? []}
                        enrollmentsByClass={enrollmentsByClass}
                        invoiceStats={props.invoiceStatusStats ?? { paid: 0, partial: 0, unpaid: 0, cancelled: 0, total: 0 }}
                        invoiceReferences={props.invoiceReferences ?? []}
                        timetable={props.timetable ?? []}
                        unreadMessageCount={unreadMessageCount ?? 0}
                        recentConversations={recentConversations ?? []}
                    />
                )}

                {dashboardType === 'empty' && (
                    <div className="rounded-xl border border-gray-200 bg-white p-12 text-center shadow-card dark:border-gray-700 dark:bg-gray-800">
                        <div className="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-amber-50 text-amber-500 dark:bg-amber-500/10 dark:text-amber-400">
                            <Sparkles className="h-8 w-8" />
                        </div>
                        <h3 className="mt-4 text-lg font-semibold text-gray-900 dark:text-gray-100">
                            Welcome to the Portal
                        </h3>
                        <p className="mx-auto mt-2 max-w-md text-sm text-gray-500 dark:text-gray-400">
                            Your user account currently has no assigned roles or dashboard privileges. Please contact your system administrator to assign you appropriate roles.
                        </p>
                    </div>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
