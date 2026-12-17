<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><title>{{ $announcement->title }}</title></head>
<body>
<h1>{{ $announcement->title }}</h1>
<p>{!! nl2br(e($announcement->message)) !!}</p>
<p>Sent by the Milestone administration team.</p>
</body>
</html>
