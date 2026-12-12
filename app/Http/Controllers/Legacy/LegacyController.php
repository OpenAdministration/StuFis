<?php

namespace App\Http\Controllers\Legacy;

use App\Exceptions\LegacyDownloadException;
use App\Exceptions\LegacyJsonException;
use App\Exceptions\LegacyRedirectException;
use App\Http\Controllers\Controller;
use App\Models\Legacy\FileInfo;
use forms\projekte\auslagen\AuslagenHandler2;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LegacyController extends Controller
{
    public function bootstrap(): void
    {
        require_once base_path('legacy/lib/inc.all.php');
    }

    public function render(Request $request)
    {
        // Remembered so the catch blocks can unwind to exactly here. A legacy page renders
        // inside two nested buffers (this one and the one HTMLPageRenderer opens per
        // Renderer), and a single ob_get_clean() left the inner one open: PHP then flushed
        // it at shutdown, appending legacy HTML to the response, and it swallowed the output
        // of anything running afterwards in the same process.
        $bufferLevel = ob_get_level();

        try {
            ob_start();
            $this->bootstrap();
            require base_path('legacy/www/index.php');
            $output = ob_get_clean();

            // if wanted by the unit test the content is delivered without the layout
            if (app()->runningUnitTests() && $request->input('testing')) {
                return $output;
            }

            // otherwise with
            return view('legacy.main', [
                'content' => $output,
                // 'sectionTabs' => $this->resolveSectionTabs($request),
            ]);
        } catch (LegacyRedirectException $e) {
            // Whatever the page printed before deciding to redirect is of no use.
            $this->discardBufferedOutput($bufferLevel);

            return $e->redirect;
        } catch (LegacyJsonException $e) {
            $this->discardBufferedOutput($bufferLevel);

            return response()->json($e->content);
        } catch (LegacyDownloadException $e) {
            // A download must not be wrapped in the app layout - drop whatever the page
            // buffered and hand the file response straight back.
            $this->discardBufferedOutput($bufferLevel);

            return $e->response;
        } catch (\Exception $exception) {
            // get rid of the already printed html
            $this->discardBufferedOutput($bufferLevel);
            throw $exception;
        }
    }

    /**
     * Drops every output buffer opened since $downToLevel, leaving that level intact - it
     * belongs to whoever called us (PHPUnit opens one per test, for instance).
     */
    private function discardBufferedOutput(int $downToLevel): void
    {
        while (ob_get_level() > $downToLevel) {
            ob_end_clean();
        }
    }

    public function renderFile($auslagen_id, $beleg_id, $hash): Factory|View
    {
        $finfo = FileInfo::where(['hashname' => $hash, 'link' => $beleg_id])->firstOrFail();
        $name = $finfo->filename ?? 'error';
        $path = "/auslagen/$auslagen_id/$hash/$name.pdf";

        return view('components.inlineFile', ['src' => $path]);
    }

    public function belegePdf(int $project_id, int $auslagen_id, int $version, ?string $file_name = null)
    {
        $ah = $this->authorizedPdfHandler($project_id, $auslagen_id, 'belege-pdf');
        // file was generated and requested by the iframe
        if ($file_name !== null) {
            return \Storage::response(
                "auslagen/$auslagen_id/belege-pdf-v$version.pdf",
                $file_name
            );
        }
        // generate file and iframe to display it
        $ah->generate_belege_pdf();
        $path = route('legacy.belege-pdf', [
            'projekt_id' => $project_id,
            'auslagen_id' => $auslagen_id,
            'version' => $version,
            'file_name' => "Belege-IP$project_id-A$auslagen_id.pdf",
        ]);

        return view('components.inlineFile', ['src' => $path]);
    }

    public function zahlungsanweisungPdf(int $project_id, int $auslagen_id, int $version, ?string $file_name = null)
    {
        $ah = $this->authorizedPdfHandler($project_id, $auslagen_id, 'zahlungsanweisung-pdf');
        // file was generated and requested by the iframe call
        if ($file_name !== null) {
            return \Storage::response(
                "/auslagen/$auslagen_id/zahlungsanweisung-v$version.pdf",
                $file_name
            );
        }
        // generate file and iframe to request it
        $ah->generate_zahlungsanweisung_pdf();
        $path = route('legacy.zahlungsanweisung-pdf', [
            'projekt_id' => $project_id,
            'auslagen_id' => $auslagen_id,
            'version' => $version,
            'file_name' => "Zahlungsanweisung-IP$project_id-A$auslagen_id.pdf",
        ]);

        return view('components.inlineFile', ['src' => $path]);
    }

    /**
     * The legacy handler for an Auslage's PDF, after checking the current user may see that PDF —
     * both for generating it and for fetching the generated file.
     *
     * @param  'belege-pdf'|'zahlungsanweisung-pdf'  $pdf
     */
    private function authorizedPdfHandler(int $project_id, int $auslagen_id, string $pdf): AuslagenHandler2
    {
        $this->bootstrap();
        $ah = new AuslagenHandler2([
            'pid' => $project_id,
            'aid' => $auslagen_id,
            'action' => $pdf,
        ]);
        abort_unless($ah->canViewPdf($pdf), 403);

        return $ah;
    }

    public function deliverFile($auslagen_id, $fileHash, $fileName): StreamedResponse
    {
        $path = "/auslagen/$auslagen_id/$fileHash.pdf";
        if (\Storage::exists($path)) {
            return \Storage::response($path, $fileName);
        }
        throw new FileNotFoundException("Datei $path konnte nicht gefunden werden");
    }
}
