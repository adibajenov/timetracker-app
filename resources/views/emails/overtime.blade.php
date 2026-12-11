<!doctype html>
<html>
<body style="font-family: Arial, Helvetica, sans-serif; color: #1f2937; font-size: 14px;">
<p>{{ __('Hello :name,', ['name' => $name]) }}</p>
<p>{{ __(':person confirmed overtime on :day: the day now adds up to :total. The time below was logged on :project.', ['person' => $person, 'day' => $day, 'total' => $total, 'project' => $project]) }}</p>
<table cellpadding="6" cellspacing="0" style="border-collapse: collapse; border: 1px solid #e5e7eb;">
    <tr style="background: #f3f4f6; text-align: left;">
        <th style="border: 1px solid #e5e7eb;">{{ __('Project') }}</th>
        <th style="border: 1px solid #e5e7eb;">{{ __('Activity') }}</th>
        <th style="border: 1px solid #e5e7eb;">{{ __('Time') }}</th>
        <th style="border: 1px solid #e5e7eb;">{{ __('Notes') }}</th>
    </tr>
    @foreach ($rows as $row)
        <tr>
            <td style="border: 1px solid #e5e7eb;">{{ $row['project'] }}</td>
            <td style="border: 1px solid #e5e7eb;">{{ $row['activity'] }}</td>
            <td style="border: 1px solid #e5e7eb;">{{ $row['time'] }}</td>
            <td style="border: 1px solid #e5e7eb;">{{ $row['notes'] ?? '–' }}</td>
        </tr>
    @endforeach
</table>
<p style="margin-top: 24px; color: #6b7280;">{{ __('Sent by Omni Time Tracker.') }}</p>
</body>
</html>
