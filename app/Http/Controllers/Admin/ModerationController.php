<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlockedVisitor;
use App\Models\CommentReport;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ModerationController extends Controller
{
    public function index(): View
    {
        return view('admin.moderation', ['blockedVisitors' => BlockedVisitor::latest()->paginate(25), 'reports' => CommentReport::with('comment.event')->where('status', 'open')->latest()->paginate(25, ['*'], 'reports_page')]);
    }

    public function destroy(BlockedVisitor $blockedVisitor): RedirectResponse
    {
        $blockedVisitor->delete();

        return back()->with('success', 'Blocage retiré.');
    }

    public function resolveReport(Request $request, CommentReport $report): RedirectResponse
    {
        $report->update(['status' => 'resolved', 'reviewed_by' => $request->user()->id]);
        return back()->with('success', 'Signalement traité.');
    }
}
