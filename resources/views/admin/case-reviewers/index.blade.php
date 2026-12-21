@extends('layouts.dashboard')

@section('title', 'ผู้ทบทวนเคส')

@section('content')
<div class="max-w-3xl">
    <h1 class="text-xl font-bold text-slate-800 mb-1">ผู้ทบทวนเคส</h1>
    <p class="text-sm text-slate-600 mb-5">
        ผู้ที่ได้รับสิทธิ์บันทึกผลการทบทวนเคสและแผนแก้ไขได้ ผู้ใช้คนอื่นดูได้อย่างเดียว
        ผู้ดูแลระบบไม่ได้สิทธิ์นี้โดยอัตโนมัติ หากต้องการบันทึกเอง ให้สิทธิ์ตัวเองด้วย เลือกได้เฉพาะผู้ที่เคยเข้าสู่ระบบ
    </p>

    <div class="bg-white rounded-2xl shadow-sm border border-slate-200">
        <ul class="divide-y divide-slate-100">
            @forelse($users as $user)
                @php($reviewer = $reviewers->get($user->id))
                <li class="flex items-center justify-between gap-3 px-4 py-3">
                    <div class="min-w-0">
                        <div class="text-sm font-medium text-slate-900 truncate">{{ $user->name }}</div>
                        <div class="text-xs text-slate-500">{{ $user->username }}@if(in_array($user->id, $adminIds, true)) · ผู้ดูแลระบบ@endif</div>
                    </div>

                    @if($reviewer)
                        <form method="POST" action="{{ route('admin.case-reviewers.destroy', $reviewer) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit"
                                    class="text-sm px-3 py-1.5 rounded-md border border-red-200 text-red-700 hover:bg-red-50 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500">
                                ถอนสิทธิ์
                            </button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('admin.case-reviewers.store') }}">
                            @csrf
                            <input type="hidden" name="user_id" value="{{ $user->id }}">
                            <button type="submit"
                                    class="text-sm px-3 py-1.5 rounded-md bg-indigo-600 text-white hover:bg-indigo-700 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                                ให้สิทธิ์
                            </button>
                        </form>
                    @endif
                </li>
            @empty
                <li class="px-4 py-6 text-sm text-slate-500 text-center">ยังไม่มีผู้ใช้ที่เคยเข้าสู่ระบบ</li>
            @endforelse
        </ul>
    </div>
</div>
@endsection
