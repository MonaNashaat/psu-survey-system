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
    <div class="monitoring-pagination">{{ $surveys->links() }}</div>
@endsection

@push('styles')
    <style>
        .monitoring-pagination nav {
            display: flex;
            justify-content: center;
            margin-block: 12px 20px;
        }

        .monitoring-pagination nav > div:first-child {
            display: none;
        }

        .monitoring-pagination nav > div:last-child > span,
        .monitoring-pagination nav > div:last-child > a {
            display: inline-flex;
            min-width: 34px;
            height: 34px;
            align-items: center;
            justify-content: center;
            margin-inline: 2px;
            padding-inline: 9px;
            border: 1px solid var(--border);
            border-radius: 8px;
            background: #fff;
            color: var(--primary);
            font-size: 0.8rem;
        }
    </style>
@endpush
