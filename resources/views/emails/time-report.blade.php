<!doctype html>
<html>
<body style="font-family: Arial, Helvetica, sans-serif; color: #1f2937; font-size: 14px;">
<p>{{ __('Hello :name,', ['name' => $name]) }}</p>
<p>{{ $intro }}</p>
@foreach ($sections as $section)
    <h3 style="margin: 24px 0 8px;">{{ $section['heading'] }} ({{ count($section['rows']) }})</h3>
    <table cellpadding="6" cellspacing="0" style="border-collapse: collapse; border: 1px solid #e5e7eb;">
        <tr style="background: #f3f4f6; text-align: left;">
            @foreach ($section['columns'] as $column)
                <th style="border: 1px solid #e5e7eb;">{{ $column }}</th>
            @endforeach
        </tr>
        @foreach ($section['rows'] as $row)
            <tr>
                @foreach ($row as $cell)
                    <td style="border: 1px solid #e5e7eb;">{{ $cell }}</td>
                @endforeach
            </tr>
        @endforeach
    </table>
@endforeach
<p style="margin-top: 24px; color: #6b7280;">{{ __('Sent by Omni Time Tracker.') }}</p>
</body>
</html>
