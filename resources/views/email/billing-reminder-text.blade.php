{{ $subject ?? 'Billing reminder for '.$organizationName }}

{{ $body }}

Plan: {{ $planName }}

{{ $footer ?? 'Sign in to MaliManager to pay from the Billing page. To change how you receive these reminders, update your notification preference in settings.' }}
