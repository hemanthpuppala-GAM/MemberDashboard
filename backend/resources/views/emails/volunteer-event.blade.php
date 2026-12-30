<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body style="margin:0;padding:0;background:#F3EAD3;font-family:Georgia,'Times New Roman',serif;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#F3EAD3;padding:32px 16px;">
<tr><td align="center">
<table role="presentation" width="560" cellspacing="0" cellpadding="0" style="max-width:560px;width:100%;background:#FFFDF8;border:1px solid #E8DDBF;border-radius:16px;overflow:hidden;">
    <tr><td style="background:#14241C;padding:22px 28px;text-align:center;">
        <p style="margin:0;font-size:15px;color:#E8CF83;">Golden Age Wisdom</p>
        <p style="margin:6px 0 0;font-size:22px;line-height:1.3;color:#F3EAD3;">{{ $event->title }}</p>
    </td></tr>
    <tr><td style="padding:28px;">
        <p style="margin:0 0 12px;font-size:17px;line-height:1.6;color:#14241C;">Namaste {{ $greeting }},</p>
        <p style="margin:0 0 18px;font-size:16px;line-height:1.6;color:#2E3A33;">{{ $line }}</p>
        @if ($note)
        <p style="margin:0 0 18px;padding:12px 16px;background:#FBF3DC;border-radius:12px;font-size:15px;line-height:1.6;color:#14241C;">{!! nl2br(e($note)) !!}</p>
        @endif
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#F6F1E6;border-radius:12px;">
            @foreach ($rows as $label => $value)
            <tr>
                <td style="padding:9px 8px 9px 16px;width:92px;vertical-align:top;font-family:Arial,Helvetica,sans-serif;font-size:13.5px;line-height:1.5;color:#7A5E22;">{{ $label }}</td>
                <td style="padding:9px 16px 9px 8px;vertical-align:top;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;color:#14241C;word-break:break-word;">
                    @if (str_starts_with((string) $value, 'https://'))<a href="{{ $value }}" style="color:#7A4A0A;">{{ $value }}</a>@else{!! nl2br(e($value)) !!}@endif
                </td>
            </tr>
            @endforeach
        </table>
        @foreach ($buttons as $i => $b)
        <p style="margin:{{ $i ? 10 : 22 }}px 0 0;text-align:center;"><a href="{{ $b['url'] }}" style="display:inline-block;padding:13px 26px;border-radius:999px;{{ $i ? 'border:1px solid #C9A24A;color:#14241C;' : 'background:#C9A24A;color:#14241C;' }}font-family:Arial,Helvetica,sans-serif;font-size:15px;font-weight:bold;text-decoration:none;">{{ $b['label'] }}</a></p>
        @endforeach
        <p style="margin:24px 0 0;font-size:14px;line-height:1.6;color:#5A5546;">Golden Age Wisdom seva team</p>
    </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
