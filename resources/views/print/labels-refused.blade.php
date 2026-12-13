{{-- What the hidden print frame of S-55 receives when the labels cannot be printed as asked (A-LBL-01): S-55 reads the reasons and shows them; nothing here is printed. --}}
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="robots" content="noindex">
<title>Label tidak bisa dicetak</title>
</head>
<body data-print-error>
<h1>Label tidak bisa dicetak</h1>
<ul>
@foreach ($reasons as $reason)
<li data-test="label-refusal">{{ $reason }}</li>
@endforeach
</ul>
</body>
</html>
