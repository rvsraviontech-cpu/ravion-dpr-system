<?php
namespace App\Services\ClientControl\Push;
use App\Models\ClientUser;
use App\Services\ClientControl\ClientNotifications;
use App\Jobs\SendClientPushNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
final class ClientPushDelivery {
 public function enqueue(string $notificationId, int $clientId): int {
  if (!config('my_ravion_push.enabled')) return 0;
  $client = ClientUser::find($clientId);
  if (!$client || !app(ClientNotifications::class)->visible($client)->where('notifications.id',$notificationId)->whereNotNull('data->record_id')->exists()) return 0;
  $count=0;
  foreach (DB::table('client_mobile_push_tokens as p')->join('personal_access_tokens as s','s.id','=','p.personal_access_token_id')->where('s.tokenable_type',$client->getMorphClass())->where('s.tokenable_id',$clientId)->select('p.*')->get() as $p) {
   DB::transaction(function () use ($p,$notificationId,&$count) {
    $inserted=DB::table('client_mobile_push_deliveries')->insertOrIgnore(['notification_id'=>$notificationId,'registration_id'=>$p->id,'session_id'=>$p->personal_access_token_id,'token_hash'=>$p->token_hash,'status'=>'pending','attempts'=>0,'created_at'=>now(),'updated_at'=>now()]);
    if ($inserted) {
     $id=DB::table('client_mobile_push_deliveries')->where('notification_id',$notificationId)->where('registration_id',$p->id)->where('token_hash',$p->token_hash)->value('id');
     SendClientPushNotification::dispatch((int)$id)->onConnection('database')->onQueue('my-ravion-push')->beforeCommit(); $count++;
    }
   });
  }
  return $count;
 }
 public function registration(object $d): ?object {
  return DB::table('client_mobile_push_tokens')->where('id',$d->registration_id)->where('personal_access_token_id',$d->session_id)->where('token_hash',$d->token_hash)->first();
 }
 public function authorizedToken(object $d): ?string {
  $p=$this->registration($d); if (!$p) return null;
  $s=\Laravel\Sanctum\PersonalAccessToken::find($d->session_id);
  if (!$s || !$s->expires_at || !$s->expires_at->isFuture()) return null;
  $expiration=config('sanctum.expiration');
  if ($expiration && !$s->created_at->gt(now()->subMinutes((int)$expiration))) return null;
  $client=ClientUser::find($s->tokenable_id);
  if (!$client || $s->tokenable_type!==$client->getMorphClass() || $client->status!=='Active' || $client->deactivated_at!==null || $client->must_change_password) return null;
  if (!in_array('client-mobile',$s->abilities??[],true) || !in_array('credentials:'.hash_hmac('sha256',$client->getAuthPassword(),(string)config('app.key')),$s->abilities??[],true) || !str_starts_with($s->name,$p->platform.' | ')) return null;
  if (!app(ClientNotifications::class)->visible($client)->where('notifications.id',$d->notification_id)->whereNotNull('data->record_id')->exists()) return null;
  try { $token=Crypt::decryptString($p->encrypted_token); } catch (\Exception) { return null; }
  return hash_equals($d->token_hash,hash('sha256',$token)) && $this->registration($d) ? $token : null;
 }
}
