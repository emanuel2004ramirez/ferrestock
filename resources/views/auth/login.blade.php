<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Iniciar sesión · FerreStock</title>
    @include('layouts.partials.favicon')
    <link rel="stylesheet" href="{{ asset('login-ring.css') }}?v=2">
</head>
<body>
    <main class="ring">
        <i aria-hidden="true" style="--clr:#00ff0a"></i>
        <i aria-hidden="true" style="--clr:#ff0057"></i>
        <i aria-hidden="true" style="--clr:#fffd44"></i>
        <form class="login" method="POST" action="{{ route('login.store') }}">
            @csrf
            <h2>Iniciar sesión</h2>
            <div class="inputBx">
                <input type="email" name="email" placeholder="Correo electrónico" aria-label="Correo electrónico" value="{{ old('email') }}" autocomplete="username" maxlength="255" required>
            </div>
            <div class="inputBx">
                <input type="password" name="password" placeholder="Contraseña" aria-label="Contraseña" autocomplete="current-password" required>
            </div>
            @if ($errors->any())
                <p class="error" role="alert">{{ $errors->first() }}</p>
            @endif
            <div class="inputBx"><input type="submit" value="Ingresar"></div>
        </form>
    </main>
</body>
</html>
