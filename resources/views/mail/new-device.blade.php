<x-mail::layout>
<x-slot:header>
<x-mail::header :url="$siteUrl">
{{ $siteName }}
</x-mail::header>
</x-slot:header>

# {{ __('Hello!') }}

{{ $intro }}

> **{{ __('Account:') }}** {{ $account }}<br/>
> **{{ __('Time:') }}** {{ $time }}<br/>
> **{{ __('IP Address:') }}** {{ $ipAddress }}<br/>
> **{{ __('Browser:') }}** {{ $browser }}<br/>
@if ($location !== null)
> **{{ __('Location:') }}** {{ $location }}
@endif

{{ __('If this was you, you can ignore this alert. If you suspect any suspicious activity on your account, please change your password.') }}

{{ __('Regards,') }}<br/>
{{ $signOff }}

<x-slot:footer>
<x-mail::footer>
{{ $signOff }}
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
