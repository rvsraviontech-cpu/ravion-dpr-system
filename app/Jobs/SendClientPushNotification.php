<?php
namespace App\Jobs;
use App\Services\ClientControl\Push\ClientPushDelivery;
use App\Services\ClientControl\Push\FirebaseMessaging;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
final class SendClientPushNotification implements ShouldQueue {
 use Queueable;
 public int $tries=4;
 public int $timeout=60;
 public function __construct(public int $deliveryId) {}
 public function backoff(): array { return [60,180,600]; }
 public function handle(ClientPushDelivery $service, FirebaseMessaging $firebase): void {
  $q=DB::table('client_mobile_push_deliveries')->where('id',$this->deliveryId);
  // A lost worker may have sent the message before dying. Do not replay
  // an ambiguous delivery automatically. The database queue retry_after
  // must exceed the worker timeout (60 seconds).
  $staleBefore=now()->subSeconds(75);
  (clone $q)->where('status','processing')->where('updated_at','<=',$staleBefore)
   ->update(['status'=>'failed','outcome'=>'interrupted_delivery_unknown','updated_at'=>now()]);
  (clone $q)->whereIn('status',['pending','retry'])->where('attempts','>=',4)
   ->update(['status'=>'failed','outcome'=>'attempt_limit','updated_at'=>now()]);
  $claimed=(clone $q)->whereIn('status',['pending','retry'])->where('attempts','<',4)
   ->update(['status'=>'processing','attempts'=>DB::raw('attempts + 1'),'updated_at'=>now()]);
  if (!$claimed) {
   if ((clone $q)->where('status','processing')->exists()) $this->release(90);
   return;
  }
  $d=$q->first();
  $status='failed'; $outcome='unexpected'; $retry=false;
  try {
   $token=config('my_ravion_push.enabled') ? $service->authorizedToken($d) : null;
   if (!$token) { $status='skipped'; $outcome='disabled_or_unauthorized'; }
   else {
    $r=$firebase->send($token,false); $http=(int)$r['http_status'];
    if ($r['success']) { $status='accepted'; $outcome='fcm_accepted'; }
    elseif ($http===404 && $r['fcm_error']==='UNREGISTERED') {
     DB::table('client_mobile_push_tokens')->where('id',$d->registration_id)->where('personal_access_token_id',$d->session_id)->where('token_hash',$d->token_hash)->delete(); $outcome='unregistered';
    } else { $retry=in_array($http,[429,500,502,503,504],true); $outcome='http_'.$http; }
   }
  } catch (\Throwable) { $retry=true; $outcome='delivery_exception'; }
  if ($retry && $d->attempts<4) $status='retry';
  $updated=$q->where('status','processing')->where('attempts',$d->attempts)->update(['status'=>$status,'outcome'=>$outcome,'updated_at'=>now()]);
  if ($updated && $status==='retry') $this->release($this->backoff()[min($d->attempts-1,2)]);
 }
 public function failed(?\Throwable $e): void {
  DB::table('client_mobile_push_deliveries')->where('id',$this->deliveryId)->where(function ($query) { $query->whereIn('status',['pending','retry'])->orWhere(function ($processing) { $processing->where('status','processing')->where('updated_at','<=',now()->subSeconds(75)); }); })->update(['status'=>'failed','outcome'=>'worker_failure','updated_at'=>now()]);
 }
}
