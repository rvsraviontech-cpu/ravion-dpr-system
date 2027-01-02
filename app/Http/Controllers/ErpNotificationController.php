<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use App\Services\ClientControl\SupportNotifications;
use App\Notifications\ClientStageDueNotification;
use App\Notifications\SupportTicketNotification;
use App\Notifications\ProductReviewNotification;
use App\Notifications\UrgentPaymentNotification;
use App\Models\ProductReview;
class ErpNotificationController extends Controller {
 private function user(Request $r) { $u=$r->user('web'); abort_unless($u && $u->isActive(),403); return $u; }
 public function index(Request $r) { $u=$this->user($r); $notifications=$u->notifications()->paginate(25); return response()->view('notifications.index',compact('notifications'))->header('Cache-Control','private, no-store'); }
 public function open(Request $r,string $id) { $u=$this->user($r); $n=$u->notifications()->findOrFail($id); if($n->type===UrgentPaymentNotification::class) { abort_unless($u->hasPermission('accounts.view'),403); $n->markAsRead(); return redirect()->route('accounts.bills.show',(int)($n->data['bill_id']??0)); } if($n->type===ClientStageDueNotification::class) { abort_unless($u->hasPermission('client_collections.view'),403); $n->markAsRead(); return redirect()->route('accounts.collections.show',(int)($n->data['project_id']??0)); } if($n->type===ProductReviewNotification::class) return $this->openProductReview($u,$n); abort_unless($n->type===SupportTicketNotification::class,404); $ticket=(int)($n->data['ticket_id']??0); abort_unless(SupportNotifications::canOpen($u,$ticket),403); $n->markAsRead(); return redirect()->route('client-control.admin.support.tickets.show',$ticket); }
 private function openProductReview($u,$n) { abort_unless($u->hasPermission('material_types.approve'),403); $review=ProductReview::findOrFail((int)($n->data['review_id']??0)); $n->markAsRead(); return redirect()->route('product-reviews.show',$review); }
 public function read(Request $r,string $id) { $this->user($r)->notifications()->findOrFail($id)->markAsRead(); return back(); }
 public function readAll(Request $r) { $this->user($r)->unreadNotifications()->update(['read_at'=>now()]); return back(); }
}
