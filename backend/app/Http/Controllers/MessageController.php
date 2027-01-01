<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\Order;
use App\Models\User;
use App\Services\EmailNotificationService;
use App\Services\ImageStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\File;

class MessageController extends Controller
{
    public function clients(Request $request): JsonResponse
    {
        $this->admin($request);
        $latestMessage = Message::query()
            ->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
            ->whereColumn('conversations.user_id', 'users.id')
            ->where('conversations.subject', 'Order support')
            ->orderByDesc('messages.created_at')
            ->orderByDesc('messages.id')
            ->limit(1);
        $clients=User::where('role','client')
            ->withCount(['orders as completed_orders'=>fn($q)=>$q->where('delivery_status','delivered')])
            ->withSum(['orders as total_spend'=>fn($q)=>$q->where('delivery_status','delivered')],'total_amount')
            ->addSelect(['unread_messages'=>Message::query()
                ->selectRaw('count(*)')
                ->join('conversations','conversations.id','=','messages.conversation_id')
                ->whereColumn('conversations.user_id','users.id')
                ->whereColumn('messages.sender_id','users.id')
                ->whereNull('messages.read_at')])
            ->addSelect([
                'last_message_body' => (clone $latestMessage)->select('messages.body'),
                'last_message_at' => (clone $latestMessage)->select('messages.created_at'),
            ])->orderBy('name')->get();

        return response()->json($clients->map(function($user) {
            $segment=$user->customerSegment();
            return ['id'=>'C-'.$user->id,'userId'=>$user->id,'name'=>$user->name,'email'=>$user->email,'phone'=>$user->phone,'address'=>$user->address,'landmark'=>$user->landmark,'marketingConsent'=>(bool)$user->marketing_consent,'registeredAt'=>$user->created_at?->format('M j, Y'),'completedOrders'=>$user->completed_orders,'totalSpend'=>(float)($user->total_spend??0),'unreadMessages'=>(int)$user->unread_messages,'segment'=>str($segment)->replace('_client','')->title()->toString(),'offer'=>$segment==='new_client'?'NEW10':($segment==='old_client'?'LOYAL12':'GLOW250'),
                'lastMessage' => $user->last_message_body ?: ($user->last_message_at ? 'Photo attachment' : null),
                'lastMessageAt' => $user->last_message_at ? \Illuminate\Support\Carbon::parse($user->last_message_at)->toIso8601String() : null,
            ];
        }));
    }

    public function storeClient(Request $request): JsonResponse
    {
        $this->admin($request);
        $data=$request->validate(['name'=>['required','string','min:2','max:120','regex:/^[\pL\pM][\pL\pM .\'\-]{1,119}$/u'],'email'=>['required','email:rfc','max:255','unique:users,email'],'phone'=>['required','string','regex:/^(?:\+63|0)9(?:[ -]?\d){9}$/'],'address'=>['nullable','string','min:8','max:1000','regex:/\pL/u'],'password'=>['required','string','min:8','confirmed'],'marketing_consent'=>['sometimes','boolean']]);
        $user=User::create(['name'=>$data['name'],'email'=>strtolower($data['email']),'phone'=>$data['phone'],'address'=>$data['address']??null,'password'=>Hash::make($data['password']),'role'=>'client','marketing_consent'=>$data['marketing_consent']??false]);
        return response()->json(['userId'=>$user->id,'name'=>$user->name,'message'=>'Customer created.'],201);
    }

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user(),401);
        $userId=$request->user()->role==='admin' ? (int)$request->query('user_id') : $request->user()->id;
        abort_unless($userId,422,'A customer is required.');
        $conversation=Conversation::firstOrCreate(['user_id'=>$userId,'subject'=>'Order support'],['status'=>'open']);
        if($request->user()->role==='admin') $conversation->messages()->where('sender_id',$userId)->whereNull('read_at')->update(['read_at'=>now()]);
        else $conversation->messages()->whereHas('sender',fn($q)=>$q->where('role','admin'))->whereNull('read_at')->update(['read_at'=>now()]);
        return response()->json($conversation->messages()->with('sender')->oldest()->get()->map(fn($message)=>$this->payload($message)));
    }

    public function unreadCount(Request $request): JsonResponse
    {
        abort_unless($request->user(),401);
        if($request->user()->role==='admin') return response()->json(['count'=>0]);
        $count=Message::whereHas('conversation',fn($q)=>$q->where('user_id',$request->user()->id))->whereHas('sender',fn($q)=>$q->where('role','admin'))->whereNull('read_at')->count();
        return response()->json(['count'=>$count]);
    }

    public function notificationState(Request $request): JsonResponse
    {
        $user=$request->user();
        abort_unless($user,401);

        if($user->role==='admin') {
            $unread=Message::whereHas('sender',fn($query)=>$query->where('role','client'))
                ->whereNull('read_at')->count();
            $pending=Order::where('delivery_status','pending')->whereNull('archived_at')->count();
            $messageVersion=Message::max('updated_at');
            $orderVersion=Order::max('updated_at');
        } else {
            $conversationIds=Conversation::where('user_id',$user->id)->select('id');
            $messages=Message::whereIn('conversation_id',$conversationIds);
            $unread=(clone $messages)->whereHas('sender',fn($query)=>$query->where('role','admin'))
                ->whereNull('read_at')->count();
            $pending=Order::where('user_id',$user->id)->where('delivery_status','pending')->whereNull('archived_at')->count();
            $messageVersion=(clone $messages)->max('updated_at');
            $orderVersion=Order::where('user_id',$user->id)->max('updated_at');
        }

        return response()->json([
            'unreadMessages'=>$unread,
            'pendingOrders'=>$pending,
            'messagesVersion'=>(string)($messageVersion??''),
            'ordersVersion'=>(string)($orderVersion??''),
        ],200,['Cache-Control'=>'private, no-store, max-age=0']);
    }

    public function store(Request $request, EmailNotificationService $notifications, ImageStorageService $images): JsonResponse
    {
        abort_unless($request->user(),401);
        $data=$request->validate([
            'text'=>['nullable','string','max:2000','required_without:photo'],
            'photo'=>['nullable','required_without:text',File::image()->types(['jpg','jpeg','png','webp'])->max(5*1024)],
            'user_id'=>['nullable','integer','exists:users,id'],
        ]);
        $userId=$request->user()->role==='admin' ? ($data['user_id']??null) : $request->user()->id; abort_unless($userId,422,'A customer is required.');
        $conversation=Conversation::firstOrCreate(['user_id'=>$userId,'subject'=>'Order support'],['status'=>'open']);
        $photo=$request->file('photo');
        $message=Message::create([
            'conversation_id'=>$conversation->id,
            'sender_id'=>$request->user()->id,
            'body'=>trim($data['text']??''),
            'attachment_path'=>$photo ? $images->messageAttachment($photo) : null,
            'attachment_name'=>$photo ? $photo->getClientOriginalName() : null,
            'attachment_mime'=>$photo ? 'image/jpeg' : null,
        ]);
        $customer=User::whereKey($userId)->where('role','client')->firstOrFail();
        $notificationText=$message->body ?: 'Sent a photo attachment.';
        if($request->user()->role==='admin') $notifications->customerForMessage($customer,$request->user(),$notificationText);
        else $notifications->adminsForMessage($customer,$notificationText);
        $message->setRelation('sender',$request->user());
        return response()->json($this->payload($message),201);
    }

    public function attachment(Request $request, Message $message)
    {
        abort_unless($request->user(),401);
        $message->loadMissing('conversation');
        abort_unless($request->user()->role==='admin'||$message->conversation->user_id===$request->user()->id,403);
        abort_unless($message->attachment_path,404);
        $disk=Storage::disk('local')->exists($message->attachment_path)?Storage::disk('local'):Storage::disk('public');
        abort_unless($disk->exists($message->attachment_path),404);

        return $disk->response(
            $message->attachment_path,
            $message->attachment_name ?: 'message-photo.jpg',
            ['Content-Type'=>$message->attachment_mime ?: 'image/jpeg','Cache-Control'=>'private, no-store, max-age=0']
        );
    }

    private function payload(Message $message): array
    {
        $portal=request()->user()?->role==='admin'?'admin':'customer';
        return [
            'id'=>$message->id,
            'from'=>$message->sender->role==='admin'?'support':'customer',
            'text'=>$message->body,
            'attachment'=>$message->attachment_path ? [
                'url'=>route('messages.attachment',$message,absolute:false).'?portal='.$portal,
                'name'=>$message->attachment_name ?: 'Photo attachment',
                'mime'=>$message->attachment_mime ?: 'image/jpeg',
            ] : null,
            'time'=>$message->created_at->format('M j, Y · g:i A'),
            'timestamp'=>$message->created_at->toIso8601String(),
            ...($portal === 'admin' ? ['read' => $message->read_at !== null] : []),
        ];
    }

    private function admin(Request $request): void { abort_unless($request->user()?->role==='admin',403); }
}
