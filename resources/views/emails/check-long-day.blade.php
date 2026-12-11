<!doctype html>
<html>
<body style="font-family: Arial, Helvetica, sans-serif; color: #1f2937; font-size: 14px;">
<p>{{ __('Hello :name,', ['name' => $name]) }}</p>
<p>{{ __('Your time on :day adds up to :total, which is more than :limit. Please check that it is correct.', ['day' => $day, 'total' => $total, 'limit' => $limit]) }}</p>
<p>{{ __('You can look at it and change it on your Timesheet:') }} <a href="{{ $link }}">{{ $link }}</a></p>
<p style="margin-top: 24px; color: #6b7280;">{{ __('This was requested by :person.', ['person' => $requestedBy]) }} {{ __('Sent by Omni Time Tracker.') }}</p>
</body>
</html>
