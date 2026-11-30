<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\WebauthnCredential;
use App\Services\PasskeyService;
use App\Services\TotpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use RuntimeException;

class SecurityController extends Controller
{
    /**
     * Tela de sugestão de ativação de Passkey após finalizar o cadastro.
     */
    public function passkeySuggestion(): View
    {
        return view('auth.passkey-suggestion');
    }

    /**
     * Central de Segurança do Usuário (TOTP e Passkeys).
     */
    public function index(TotpService $totpService): View
    {
        $user = Auth::user();
        $credentials = $user->webauthnCredentials()->latest()->get();

        // Se o usuário ainda não tem TOTP ativo, gera um segredo para configuração
        $pendingSecret = session('totp_pending_secret');
        if (! $user->isTotpEnabled() && ! $pendingSecret) {
            $pendingSecret = $totpService->generateSecret();
            session(['totp_pending_secret' => $pendingSecret]);
        }

        $totpUri = $pendingSecret ? $totpService->getOtpAuthUrl($user->name, $user->email, $pendingSecret) : null;
        $totpQrSvg = $totpUri ? $totpService->generateQrCodeSvg($totpUri) : null;
        $activeTab = 'seguranca';

        return view('profile.edit', compact('user', 'credentials', 'pendingSecret', 'totpUri', 'totpQrSvg', 'activeTab'));
    }

    /**
     * Habilita o TOTP após conferência de código digitado.
     */
    public function enableTotp(Request $request, TotpService $totpService): RedirectResponse
    {
        $user = Auth::user();
        if ($user->isTotpEnabled()) {
            session()->forget('totp_pending_secret');

            return redirect()->route('security.index')
                ->with('error', 'A autenticação em duas etapas já está ativada.');
        }

        $request->validate([
            'code' => ['required', 'string', 'size:6'],
        ], [
            'code.required' => 'Informe o código do aplicativo autenticador.',
            'code.size' => 'O código deve ter 6 dígitos.',
        ]);

        $pendingSecret = session('totp_pending_secret');
        if (! $pendingSecret) {
            return back()->withErrors(['code' => 'Sessão de configuração expirada. Recarregue a página.']);
        }

        $matchedSlice = $totpService->verifyAndGetSlice((string) $pendingSecret, (string) $request->input('code'));
        if ($matchedSlice === null) {
            return back()->withErrors(['code' => 'Código de autenticação incorreto. Verifique o horário do seu celular.']);
        }

        $user->update([
            'totp_secret' => $pendingSecret,
            'totp_enabled_at' => now(),
            'totp_last_used_slice' => $matchedSlice,
        ]);

        session()->forget('totp_pending_secret');

        return redirect()->route('security.index')->with('success', 'Autenticação em duas etapas (TOTP) ativada com sucesso!');
    }

    /**
     * Desabilita o TOTP pelo próprio usuário.
     */
    public function disableTotp(): RedirectResponse
    {
        $user = Auth::user();
        $user->update([
            'totp_secret' => null,
            'totp_enabled_at' => null,
            'totp_last_used_slice' => null,
        ]);

        return redirect()->route('security.index')->with('success', 'Autenticação em duas etapas (TOTP) desativada.');
    }

    /**
     * Opções de desafio WebAuthn para registrar uma nova Passkey.
     */
    public function passkeyRegisterOptions(Request $request, PasskeyService $passkeyService): JsonResponse
    {
        return response()->json(
            $passkeyService->generateRegistrationOptions(Auth::user(), $request)
        );
    }

    /**
     * Salva uma Passkey registrada com validação criptográfica do desafio e chave SPKI.
     */
    public function passkeyRegisterStore(Request $request, PasskeyService $passkeyService): JsonResponse
    {
        $validated = $request->validate([
            'id' => ['required', 'string'],
            'clientDataJSON' => ['required', 'string'],
            'publicKeySpki' => ['required', 'string'],
            'publicKeyAlg' => ['nullable', 'integer'],
            'name' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $credential = $passkeyService->verifyAndStoreRegistration(Auth::user(), $validated, $request);

            return response()->json([
                'success' => true,
                'id' => $credential->uuid,
            ]);
        } catch (RuntimeException|\InvalidArgumentException $e) {
            return response()->json([
                'error' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Remove uma Passkey.
     */
    public function passkeyDestroy(WebauthnCredential $credential): RedirectResponse
    {
        if ($credential->user_id !== Auth::id()) {
            abort(403);
        }

        $credential->delete();

        return back()->with('success', 'Passkey removida com sucesso.');
    }
}
