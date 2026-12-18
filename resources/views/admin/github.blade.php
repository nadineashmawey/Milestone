@extends('layouts.admin')

@section('title', 'Private GitHub repositories')

@push('styles')
    <link rel="stylesheet" href="{{ route('admin.assets.css', ['path' => 'pages/admin-support.css']) }}">
@endpush

@section('content')
<x-admin.page-header eyebrow="Admin · System" title="Private GitHub repositories" description="Register Milestone on GitHub once, so team leaders can connect private repositories." />

<section class="card support-block" aria-labelledby="register-title">
    <h2 id="register-title">Register Milestone on GitHub</h2>
    <p>The button opens GitHub with everything filled in. Sign in if it asks you to, then press <strong>Create GitHub App</strong>. GitHub sends you back here.</p>
    <ul>
        <li>The app belongs to the GitHub account you use. You can delete it there at any time.</li>
        <li>It can only read, and only the repositories their owners pick.</li>
        <li>Its settings are saved in the <code>.env</code> file on this computer, which is never pushed to GitHub. Don’t share them.</li>
    </ul>
    <form method="POST" action="https://github.com/settings/apps/new?state={{ $state }}">
        <input type="hidden" name="manifest" value="{{ json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}">
        <button class="btn" type="submit" style="margin-top:1rem">Continue on GitHub</button>
    </form>
</section>
@endsection
