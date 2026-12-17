@extends('layouts.admin')

@section('title', 'Admin Dashboard')
@section('page-class', 'page dashboard')

@push('styles')
    <link rel="stylesheet" href="{{ route('admin.assets.css', ['path' => 'pages/admin-dashboard.css']) }}">
@endpush

@section('content')
@php
    $sessionUsers = session('admin_demo.state.users', session('admin_demo.users'));
    $activeAccountCount = $sessionUsers ? collect($sessionUsers)->where('status', 'Active')->count() : 3;
    $academicState = session('admin_demo.state.courses', []);
    $courseCount = $academicState['courseCount'] ?? 3;
    $studentCount = $academicState['studentCount'] ?? 83;
    $projectState = session('admin_demo.state.projects');
    $activeProjectCount = $projectState ? collect($projectState)->whereIn('state', ['Active', 'Transfer needed'])->count() : 3;
    $recentSessionAudit = collect(session('admin_demo.audit', []))->take(3);
@endphp
<x-admin.page-header eyebrow="System administration" title="University workspace" description="Manage people, academic structure, and retained project records.">
                    <a class="btn" href="{{ route('admin.imports') }}"
                        ><svg viewBox="0 0 24 24">
                            <path
                                d="M12 16V4m0 0L7.5 8.5M12 4l4.5 4.5M5 14v4a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-4"
                            /></svg
                        >Import users</a
                    >
</x-admin.page-header>
                <section class="metrics" aria-label="University overview">
                    <article class="card metric">
                        <span class="metric-icon"
                            ><svg viewBox="0 0 24 24">
                                <path
                                    d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z"
                                /></svg
                        ></span>
                        <div>
                            <p>Active accounts</p>
                            <strong>{{ $activeAccountCount }}</strong>
                            <p>1 pending role · 1 deactivated</p>
                        </div>
                    </article>
                    <article class="card metric">
                        <span class="metric-icon violet"
                            ><svg viewBox="0 0 24 24">
                                <path
                                    d="M3 7a2 2 0 0 1 2-2h5l2 2h7a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7Z"
                                /></svg
                        ></span>
                        <div>
                            <p>Courses</p>
                            <strong>{{ $courseCount }}</strong>
                            <p>Fall 2026</p>
                        </div>
                    </article>
                    <article class="card metric">
                        <span class="metric-icon green"
                            ><svg viewBox="0 0 24 24">
                                <rect x="3" y="3" width="7" height="7" />
                                <rect x="14" y="3" width="7" height="7" />
                                <rect x="3" y="14" width="7" height="7" />
                                <rect x="14" y="14" width="7" height="7" /></svg
                        ></span>
                        <div>
                            <p>Active projects</p>
                            <strong>{{ $activeProjectCount }}</strong>
                            <p>Academic and independent</p>
                        </div>
                    </article>
                    <article class="card metric">
                        <span class="metric-icon yellow"
                            ><svg viewBox="0 0 24 24">
                                <path
                                    d="M18 8a6 6 0 1 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9ZM10 21h4"
                                /></svg
                        ></span>
                        <div>
                            <p>Needs review</p>
                            <strong id="dashboardReviewTotal">6</strong>
                            <p>Role, data, import, and transfer items</p>
                        </div>
                    </article>
                </section>
                <section class="main-grid">
                    <article class="card panel">
                        <header>
                            <h2>Administration queue</h2>
                            <p>Items that need an administrator</p>
                        </header>
                        <ul class="queue-list">
                            <li>
                                <a href="{{ route('admin.users') }}?tab=pending"
                                    ><i class="queue-marker"></i
                                    ><span class="queue-copy"
                                        ><strong>Assign professor role</strong
                                        ><span
                                            >Dr. Lina Haddad · Verified
                                            faculty</span
                                        ></span
                                    ><svg viewBox="0 0 24 24">
                                        <path d="m9 18 6-6-6-6" /></svg
                                ></a>
                            </li>
                            <li>
                                <a href="{{ route('admin.users', ['tab' => 'requests']) }}"
                                    ><i class="queue-marker"></i
                                    ><span class="queue-copy"
                                        ><strong
                                            >Resolve <span id="dashboardRosterConflicts">3</span> roster conflicts</strong
                                        ><span
                                            >students-fall-2026.csv</span
                                        ></span
                                    ><svg viewBox="0 0 24 24">
                                        <path d="m9 18 6-6-6-6" /></svg
                                ></a>
                            </li>
                            <li>
                                <a href="{{ route('admin.projects', ['transfer' => 1]) }}"
                                    ><i class="queue-marker"></i
                                    ><span class="queue-copy"
                                        ><strong
                                            >Transfer project ownership</strong
                                        ><span
                                            >CS 342 · Professor departure</span
                                        ></span
                                    ><svg viewBox="0 0 24 24">
                                        <path d="m9 18 6-6-6-6" /></svg
                                ></a>
                            </li>
                        </ul>
                    </article>
                    <article class="card panel">
                        <header><h2>Access and retention</h2><p>Items requiring an administrator decision</p></header>
                        <ul class="queue-list">
                            <li><a href="{{ route('admin.courses') }}#ta-access"><i class="queue-marker"></i><span class="queue-copy"><strong><span id="dashboardTaReviews">0</span> TA access reviews</strong><span>Permissions and pending invitations</span></span><svg viewBox="0 0 24 24"><path d="m9 18 6-6-6-6" /></svg></a></li>
                            <li><a href="{{ route('admin.projects', ['retention' => 'expiring']) }}"><i class="queue-marker"></i><span class="queue-copy"><strong><span id="dashboardRetentionExpiry">0</span> retention deadlines approaching</strong><span>Projects expiring within 60 days</span></span><svg viewBox="0 0 24 24"><path d="m9 18 6-6-6-6" /></svg></a></li>
                        </ul>
                    </article>
                    <article class="card panel">
                        <header class="semester-header">
                            <div>
                                <h2>Current semester</h2>
                                <p>Fall 2026 · Sep 1–Dec 20</p>
                            </div>
                            <span class="badge success"
                                ><i class="dot"></i>Active</span
                            >
                        </header>
                        <div class="progress-row">
                            <span>Teaching weeks</span><strong>6 of 16</strong>
                        </div>
                        <progress value="6" max="16"></progress>
                        <dl class="semester-stats">
                            <div>
                                <dt>Courses</dt>
                                <dd>{{ $courseCount }}</dd>
                            </div>
                            <div>
                                <dt>Projects</dt>
                                <dd>6</dd>
                            </div>
                            <div>
                                <dt>Students</dt>
                                <dd>{{ $studentCount }}</dd>
                            </div>
                        </dl>
                        <a
                            class="btn secondary"
                            href="{{ route('admin.courses') }}"
                            data-manage-semester
                            >Manage semester</a
                        >
                    </article>
                </section>
                <section class="card panel">
                    <header class="activity-header">
                        <div>
                            <h2>Recent administrative activity</h2>
                            <p>Account and academic structure changes</p>
                        </div>
                        <a href="{{ route('admin.audit') }}">View audit history</a>
                    </header>
                    <ul class="activity-list">
                        @foreach ($recentSessionAudit as $entry)
                        <li><span class="avatar">UA</span><div><strong>{{ $entry['action'] }} · {{ $entry['target'] }}</strong><time>{{ $entry['time'] }}</time></div></li>
                        @endforeach
                        @if ($recentSessionAudit->isEmpty())
                        <li>
                            <span class="avatar">SA</span>
                            <div>
                                <strong
                                    >University Admin assigned TA role to Sara
                                    Ahmed</strong
                                ><time>12 minutes ago</time>
                            </div>
                        </li>
                        <li>
                            <span class="avatar">UA</span>
                            <div>
                                <strong
                                    >Fall 2026 CS 490 roster imported · 24
                                    students</strong
                                ><time>Yesterday</time>
                            </div>
                        </li>
                        <li>
                            <span class="avatar">UA</span>
                            <div>
                                <strong
                                    >Nadia Karim’s account was deactivated ·
                                    history retained</strong
                                ><time>Oct 5</time>
                            </div>
                        </li>
                        @endif
                    </ul>
                </section>
@endsection

@push('scripts')
<script>fetch(@json(route('admin.api.dashboard')), {headers:{Accept:'application/json'}}).then(response=>response.json()).then(data=>{dashboardRosterConflicts.textContent=data.roster_conflicts;dashboardTaReviews.textContent=data.ta_access_reviews;dashboardRetentionExpiry.textContent=data.retention_expiring;dashboardReviewTotal.textContent=data.roster_conflicts+data.ta_access_reviews+data.retention_expiring;}).catch(()=>{});</script>
@endpush
