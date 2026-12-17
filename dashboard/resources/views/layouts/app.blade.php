@php
    $isAdmin = (bool) ($me['is_admin'] ?? false);
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    @include('layouts.head')
    <title>@yield('title', 'لوحة التحكم') · {{ config('app.name') }}</title>
    @stack('head')
</head>
<body>
<div class="shell">
    <aside class="sidebar">
        <div class="brand">
            <img src="{{ asset('images/logo-160.png') }}" alt="شعار مصلحة السجل التجاري">
            <div>
                <div class="t1">مصلحة السجل التجاري</div>
                <div class="t2">فرع جنزور · نظام الحضور والغياب</div>
            </div>
        </div>

        <nav class="nav">
            <x-nav-link route='dashboard' icon='home' text='الرئيسية'/>

            <div class="sec">المتابعة اليومية</div>
            <x-nav-link route='employees.index' icon='users' text='الموظفون' :badge="$isAdmin ? ($badges['devices'] ?? 0) : null" color='gold'/>
            <x-nav-link route='requests.index' icon='inbox' text='الطلبات' :badge="$badges['requests'] ?? 0"/>
            <x-nav-link route='exits.index' icon='exit' text='الخروج من المنطقة' :badge="$badges['exits'] ?? 0"/>
            <x-nav-link route='selfies.index' icon='selfie' text='صور التحقق (سيلفي)'/>
            @if ($isAdmin)
                <x-nav-link route='offline.index' icon='wifi-off' text='تسجيلات دون إنترنت' :badge="$badges['offline'] ?? 0"/>
            @endif

            <div class="sec">التقارير</div>
            <x-nav-link route='reports.index' icon='chart' text='سجل الحضور' active='reports.index,reports.show'/>
            <x-nav-link route="reports.monthly" icon="calendar" text="التقرير الشهري" active="reports.monthly"/>

            @if ($isAdmin)
                <div class="sec">الإعداد</div>
                <x-nav-link route='locations.index' icon='pin' text='مناطق العمل'/>
                <x-nav-link route='shifts.index' icon='clock' text='الدوامات'/>
                <x-nav-link route='departments.index' icon='building' text='الأقسام'/>
                <x-nav-link route='holidays.index' icon='star' text='العطلات الرسمية'/>
                <x-nav-link route='policies.index' icon='camera' text='قواعد السيلفي'/>
                <x-nav-link route='announcements.index' icon='megaphone' text='الإعلانات'/>

                <div class="sec">النظام</div>
                <x-nav-link route='settings.edit' icon='settings' text='الإعدادات'/>
                <x-nav-link route='audit.index' icon='shield' text='السجل الدائم'/>
            @endif
        </nav>

        <div class="side-foot">
            <div class="who">
                <x-avatar :name="$me['name'] ?? ''"/>
                <div>
                    <div class="n">{{ $me['name'] ?? '' }}</div>
                    <div class="r">{{ $isAdmin ? 'مسؤول النظام' : 'مدير قسم' }}</div>
                </div>
            </div>
            <div class="row">
                <a class="side-btn" href="{{ route('password.edit') }}">كلمة المرور</a>
                <form method="POST" action="{{ route('logout') }}">@csrf<button class="side-btn" type="submit">تسجيل الخروج</button></form>
            </div>
        </div>
    </aside>

    <div class="main">
        <header class="topbar">
            <div class="stripe"><i></i><i></i><i></i></div>
            <div class="in">
                <button class="btn sm menu-btn" type="button" data-nav-toggle aria-label="القائمة"><x-icon name="menu"/></button>
                <div>
                    @hasSection('crumb')<div class="crumb">@yield('crumb')</div>@endif
                    <h1>@yield('title', 'لوحة التحكم')</h1>
                </div>
                <div class="act">@yield('actions')</div>
            </div>
        </header>

        <main class="content">
            @if (session('status'))
                <div class="alert ok" data-fade><x-icon name="check"/><div>{{ session('status') }}</div></div>
            @endif
            @if ($errors->any())
                <div class="alert bad"><x-icon name="alert"/>
                    <div>
                        @if ($errors->has('form') && $errors->count() === 1)
                            {{ $errors->first('form') }}
                        @else
                            لم يتم الحفظ، راجع الحقول التالية:
                            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                        @endif
                    </div>
                </div>
            @endif

            @yield('content')
        </main>
    </div>
</div>
<script src="{{ asset('js/app.js') }}?v=1"></script>
@stack('scripts')
</body>
</html>
