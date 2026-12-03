<?php
namespace App\Modules\Defectation;
use Closure;
use Illuminate\Http\Request;
final class BlockLegacyHda {
    public function handle(Request $request,Closure $next) {
        if($request->isMethod('post') && $request->input('form_code')==='hda') {
            return response()->json(['message'=>'АСП создаётся по выбранной таблице дефектовки. Используйте /defectation/acts.'],422);
        }
        return $next($request);
    }
}
