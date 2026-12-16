@extends('layouts.dashboard')

@section('title', 'ทะเบียนการติดตั้ง')

@section('content')
<div class="max-w-5xl">
    <div class="flex flex-wrap items-end justify-between gap-3 mb-4">
        <div>
            <h1 class="text-xl font-bold text-slate-800 mb-1">ทะเบียนการติดตั้ง</h1>
            <p class="text-sm text-slate-600">
                Active {{ $activeCount }} จาก {{ $total }} แห่ง · Active คือมีการรายงานตัวภายใน {{ config('rdu.registry.active_hours') }} ชั่วโมง
                @if($fetchedAt) · ข้อมูลเมื่อ {{ $fetchedAt->format('d/m/Y H:i') }} น. @endif
            </p>
        </div>
        <a href="{{ route('admin.installations.index', array_filter(['refresh' => 1, 'hidden' => $showHidden ? 1 : null])) }}"
           class="px-4 py-2 rounded-md bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">
            ดึงข้อมูลใหม่
        </a>
    </div>

    @if($failed)
        <div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800" role="status">
            ดึงข้อมูลใหม่ไม่สำเร็จ {{ $fetchedAt ? 'ข้อมูลด้านล่างเป็นของครั้งก่อน' : 'ตรวจที่อยู่และรหัสอ่านของจุดรับ' }}
        </div>
    @endif

    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-x-auto">
        <table class="w-full text-sm whitespace-nowrap">
            <thead class="bg-slate-50 text-slate-600 text-left">
                <tr>
                    <th class="px-4 py-3 font-medium">รหัส</th>
                    <th class="px-4 py-3 font-medium">โรงพยาบาล</th>
                    <th class="px-4 py-3 font-medium">สถานะ</th>
                    <th class="px-4 py-3 font-medium">รายงานล่าสุด</th>
                    <th class="px-4 py-3 font-medium">เข้าใช้ล่าสุด</th>
                    <th class="px-4 py-3 font-medium">รุ่น</th>
                    <th class="px-4 py-3 font-medium">เริ่มใช้</th>
                    <th class="px-4 py-3"><span class="sr-only">ซ่อน</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($rows as $row)
                    <tr class="{{ $row['hidden'] ? 'opacity-60' : '' }}">
                        <td class="px-4 py-3 font-mono">{{ $row['hospcode'] }}</td>
                        <td class="px-4 py-3 text-slate-800">{{ $row['name'] }}</td>
                        <td class="px-4 py-3">
                            @if($row['active'])
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-200">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500" aria-hidden="true"></span>Active
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600 ring-1 ring-slate-200">
                                    <span class="w-1.5 h-1.5 rounded-full bg-slate-400" aria-hidden="true"></span>Inactive
                                </span>
                            @endif
                        </td>
                        <td class="px-4 py-3">{{ $row['lastSeen']?->format('d/m/Y H:i') ?? '—' }}</td>
                        <td class="px-4 py-3">{{ $row['lastLoginOn'] !== '' ? $row['lastLoginOn'] : '—' }}</td>
                        <td class="px-4 py-3">{{ $row['version'] !== '' ? $row['version'] : '—' }}</td>
                        <td class="px-4 py-3">{{ $row['firstSeen']?->format('d/m/Y') ?? '—' }}</td>
                        <td class="px-4 py-3 text-right">
                            <form method="POST" action="{{ route('admin.installations.visibility') }}">
                                @csrf
                                <input type="hidden" name="hospcode" value="{{ $row['hospcode'] }}">
                                <input type="hidden" name="hidden" value="{{ $row['hidden'] ? 0 : 1 }}">
                                <button type="submit" class="text-indigo-700 hover:underline cursor-pointer">{{ $row['hidden'] ? 'แสดง' : 'ซ่อน' }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-8 text-center text-slate-500">ยังไม่มีโรงพยาบาลรายงานตัว</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($hiddenCount > 0)
        <p class="mt-3 text-sm">
            <a href="{{ route('admin.installations.index', $showHidden ? [] : ['hidden' => 1]) }}" class="text-indigo-700 hover:underline">
                {{ $showHidden ? 'ไม่แสดงแถวที่ซ่อน' : "แสดงแถวที่ซ่อน ({$hiddenCount})" }}
            </a>
        </p>
    @endif
</div>
@endsection
