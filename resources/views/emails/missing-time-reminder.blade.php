<!doctype html>
<html>
<body style="font-family: Arial, Helvetica, sans-serif; color: #1f2937; font-size: 14px;">
<p>{{ __('Hello :name,', ['name' => $name]) }}</p>
<p>{{ __('You have no time logged for these days:') }}</p>
<ul>
    @foreach ($days as $day)
        <li>{{ $day }}</li>
    @endforeach
</ul>
<p>{{ __('Please add it on your Timesheet:') }} <a href="{{ $link }}">{{ $link }}</a></p>
<p style="margin-top: 24px; color: #6b7280;">{{ __('This reminder was requested by :person.', ['person' => $requestedBy]) }} {{ __('Sent by Omni Time Tracker.') }}</p>
</body>
</html>
