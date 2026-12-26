@extends('layouts.admin')

@php
    $pageTitle = 'متابعة الاستبيانات';
    $pageSubtitle = 'ملخص الاستبيانات والردود للحسابات التي تتابعها';
@endphp

@section('content')
    <div class="grid-4">
        <div class="card stats-card">
            <div class="stats-title">إجمالي الاستبيانات</div>
            <div class="stats-value">{{ $totalMonitoredSurveys }}</div>
        </div>
        <div class="card stats-card">
            <div class="stats-title">إجمالي الردود</div>
            <div class="stats-value">{{ $totalMonitoredResponses }}</div>
        </div>
        <div class="card stats-card">
            <div class="stats-title">الحسابات المتابعة</div>
            <div class="stats-value">{{ $monitored->count() }}</div>
        </div>
        <div class="card stats-card">
            <div class="stats-title">الكليات</div>
            <div class="stats-value">{{ $facultySummary->count() }}</div>
        </div>
    </div>

    <h2>ملخص حسب الكلية</h2>
    <div class="table-wrap">
        <table>
            <thead><tr><th>الكلية</th><th>عدد الاستبيانات</th><th>عدد الردود</th></tr></thead>
            <tbody>
                @forelse($facultySummary as $row)
                    <tr>
                        <td>{{ $row['faculty']->name_ar }}</td>
                        <td>{{ $row['surveys'] }}</td>
                        <td>{{ $row['responses'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3"><div class="empty-state">لا توجد استبيانات للحسابات المحددة للمتابعة</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <h2>الاستبيانات</h2>
    <div class="table-wrap">
        <table>
            <thead><tr><th>الاستبيان</th><th>الكلية</th><th>القسم</th><th>عدد الردود</th><th>الحالة</th></tr></thead>
            <tbody>
                @forelse($surveys as $survey)
                    <tr>
                        <td>{{ $survey->title }}</td>
                        <td>{{ $survey->faculty?->name_ar ?? $survey->courseOffering?->course?->department?->faculty?->name_ar ?? '—' }}</td>
                        <td>{{ $survey->department?->name_ar ?? $survey->courseOffering?->course?->department?->name_ar ?? '—' }}</td>
                        <td>{{ $survey->responses_count }}</td>
                        <td>{{ $survey->archived_at ? 'مؤرشف' : ($survey->is_active ? 'نشط' : 'غير نشط') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="empty-state">لا توجد استبيانات للعرض</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $surveys->links('admin.monitoring.pagination') }}
@endsection

@push('styles')
    <style>
        .monitoring-pagination {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            margin-block: 12px 20px;
        }

        .monitoring-page {
            display: inline-flex;
            min-width: 64px;
            height: 36px;
            align-items: center;
            justify-content: center;
            padding-inline: 12px;
            border: 1px solid var(--border);
            border-radius: 9px;
            background: #fff;
            color: var(--primary);
            font-size: 0.8rem;
            text-decoration: none;
        }

        .monitoring-page.is-disabled {
            color: var(--text-muted);
            background: #f8fafc;
        }

        .monitoring-page-count {
            font-size: 0.8rem;
        }
    </style>
@endpush
