<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBankAccountRequest;
use App\Http\Requests\UpdateCompanyProfileRequest;
use App\Models\BankAccount;
use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SettingsController extends Controller
{
    public function company()
    {
        return view('settings.company', ['company' => auth()->user()->company]);
    }

    public function mobileCompany()
    {
        return view('mobile.profile', ['company' => auth()->user()->company]);
    }

    public function updateCompany(UpdateCompanyProfileRequest $request)
    {
        $company = $request->user()->company;
        $data = $request->validated();

        if ($request->hasFile('logo')) {
            if ($company->logo_path) {
                Storage::disk('public')->delete($company->logo_path);
            }
            $data['logo_path'] = $request->file('logo')->store('company-logos', 'public');
        }

        $letterheads = [
            [
                'field' => 'pdf_header',
                'remove' => 'remove_pdf_header',
                'column' => 'pdf_header_path',
                'width' => Company::PDF_HEADER_WIDTH,
                'height' => Company::PDF_HEADER_HEIGHT,
            ],
            [
                'field' => 'pdf_footer',
                'remove' => 'remove_pdf_footer',
                'column' => 'pdf_footer_path',
                'width' => Company::PDF_FOOTER_WIDTH,
                'height' => Company::PDF_FOOTER_HEIGHT,
            ],
        ];

        foreach ($letterheads as $cfg) {
            $column = $cfg['column'];
            if ($request->boolean($cfg['remove']) && $company->{$column}) {
                Storage::disk('public')->delete($company->{$column});
                $data[$column] = null;
            }
            if ($request->hasFile($cfg['field'])) {
                if ($company->{$column}) {
                    Storage::disk('public')->delete($company->{$column});
                }
                $data[$column] = $this->storeResizedLetterhead(
                    $request->file($cfg['field']),
                    $cfg['width'],
                    $cfg['height']
                );
            }
        }

        unset($data['logo'], $data['pdf_header'], $data['pdf_footer'], $data['remove_pdf_header'], $data['remove_pdf_footer']);

        $company->update($data);

        if ($request->boolean('from_mobile') || str_contains($request->header('referer', ''), '/mobile')) {
            return redirect()->route('mobile.profile')->with('success', 'Profil perusahaan diperbarui.');
        }

        return redirect()->route('settings.company')->with('success', 'Profil perusahaan diperbarui.');
    }

    public function bankAccounts(Request $request)
    {
        $query = BankAccount::forCompany($request->user()->company_id)->latest();

        if ($request->filled('bank')) {
            $query->where('bank_name', $request->string('bank'));
        }

        if ($request->filled('currency')) {
            $query->where('currency', $request->string('currency'));
        }

        if ($request->filled('status')) {
            $query->where('is_active', $request->string('status')->toString() === 'active');
        }

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($q) use ($search) {
                $q->where('bank_name', 'like', "%{$search}%")
                    ->orWhere('account_name', 'like', "%{$search}%")
                    ->orWhere('account_number', 'like', "%{$search}%");
            });
        }

        $bankAccounts = $query->paginate(15)->withQueryString();
        $banks = BankAccount::forCompany($request->user()->company_id)->orderBy('bank_name')->distinct()->pluck('bank_name');
        $currencies = BankAccount::forCompany($request->user()->company_id)->orderBy('currency')->distinct()->pluck('currency');

        return view('settings.bank-accounts', compact('bankAccounts', 'banks', 'currencies'));
    }

    public function storeBankAccount(StoreBankAccountRequest $request)
    {
        BankAccount::create($request->validated() + [
            'company_id' => $request->user()->company_id,
            'is_primary' => $request->boolean('is_primary'),
            'is_active' => $request->boolean('is_active', true),
        ]);

        if ($request->boolean('from_mobile') || str_contains($request->header('referer', ''), '/mobile')) {
            return redirect()->route('mobile.app')->with('success', 'Rekening bank ditambahkan.');
        }

        return redirect()->route('settings.bank-accounts')->with('success', 'Rekening bank ditambahkan.');
    }

    public function updateBankAccount(StoreBankAccountRequest $request, BankAccount $bankAccount)
    {
        $this->authorize('update', $bankAccount);
        $bankAccount->update($request->validated() + [
            'is_primary' => $request->boolean('is_primary'),
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()->route('settings.bank-accounts')->with('success', 'Rekening bank diperbarui.');
    }

    public function security(Request $request)
    {
        $user = $request->user();
        $tokens = $user->tokens()->latest()->get();

        return view('settings.security', compact('user', 'tokens'));
    }

    public function updatePassword(Request $request)
    {
        $user = $request->user();

        $rules = [
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ];

        if ($user->password) {
            $rules['current_password'] = ['required', 'string'];
        }

        $request->validate($rules);

        if ($user->password && ! \Illuminate\Support\Facades\Hash::check($request->input('current_password'), $user->password)) {
            return back()->withErrors(['current_password' => 'Kata sandi saat ini tidak sesuai.']);
        }

        $user->update([
            'password' => \Illuminate\Support\Facades\Hash::make($request->input('password')),
        ]);

        \App\Support\ActivityNotifier::record($user, 'Kata Sandi Diperbarui', 'Kata sandi akun Anda telah berhasil diperbarui.');

        return redirect()->route('settings.security')->with('success', 'Kata sandi Anda berhasil diperbarui.');
    }

    public function revokeToken(Request $request, $tokenId)
    {
        $user = $request->user();
        $token = $user->tokens()->find($tokenId);

        if ($token) {
            $token->delete();
            return redirect()->route('settings.security')->with('success', 'Akses perangkat berhasil dicabut.');
        }

        return redirect()->route('settings.security')->with('error', 'Token tidak ditemukan.');
    }

    /**
     * Store custom PDF header/footer image, force-resizing to exact target dimensions when needed.
     */
    private function storeResizedLetterhead(UploadedFile $file, int $targetWidth, int $targetHeight): string
    {
        $realPath = $file->getRealPath();
        $imageInfo = $realPath ? @getimagesize($realPath) : false;

        if ($imageInfo !== false && $imageInfo[0] === $targetWidth && $imageInfo[1] === $targetHeight) {
            return $file->store('company-letterheads', 'public');
        }

        $raw = $realPath ? @file_get_contents($realPath) : false;
        $src = $raw !== false ? @imagecreatefromstring($raw) : false;
        if ($src === false) {
            return $file->store('company-letterheads', 'public');
        }

        $srcWidth = imagesx($src);
        $srcHeight = imagesy($src);

        $dest = imagecreatetruecolor($targetWidth, $targetHeight);
        $mime = $imageInfo['mime'] ?? $file->getMimeType();
        $isJpeg = in_array($mime, ['image/jpeg', 'image/jpg'], true);

        if ($isJpeg) {
            $white = imagecolorallocate($dest, 255, 255, 255);
            imagefill($dest, 0, 0, $white);
        } else {
            imagealphablending($dest, false);
            imagesavealpha($dest, true);
            $transparent = imagecolorallocatealpha($dest, 0, 0, 0, 127);
            imagefill($dest, 0, 0, $transparent);
        }

        imagecopyresampled($dest, $src, 0, 0, 0, 0, $targetWidth, $targetHeight, $srcWidth, $srcHeight);

        ob_start();
        if ($isJpeg) {
            imagejpeg($dest, null, 92);
            $ext = 'jpg';
        } else {
            imagepng($dest, null, 6);
            $ext = 'png';
        }
        $encoded = ob_get_clean();

        unset($src, $dest);

        if ($encoded === false || $encoded === '') {
            return $file->store('company-letterheads', 'public');
        }

        $path = 'company-letterheads/' . Str::random(40) . '.' . $ext;
        Storage::disk('public')->put($path, $encoded);

        return $path;
    }
}
