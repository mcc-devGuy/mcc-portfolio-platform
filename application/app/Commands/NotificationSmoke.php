<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Platform\PlatformNotificationService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use RuntimeException;
use Throwable;

/** Verify notification ownership, read state, preferences and outbox metadata. */
final class NotificationSmoke extends BaseCommand
{
    protected $group='Testing';
    protected $name='platform:notification-smoke';
    protected $description='Verify in-app notification ownership and preference boundaries.';
    protected $usage='platform:notification-smoke';

    public function run(array $params)
    {
        $db=db_connect();
        $suffix=bin2hex(random_bytes(5));
        $now=date('Y-m-d H:i:s');
        $users=[];
        $notificationIds=[];
        $outboxKey='smoke-notification-'.$suffix;
        $service=new PlatformNotificationService($db);
        try {
            foreach(['owner','other'] as $label){
                $email=$label.'-'.$suffix.'@example.test';
                $db->table('platform_users')->insert([
                    'email'=>$email,'email_normalized'=>$email,
                    'display_name'=>ucfirst($label).' Notification Smoke',
                    'account_status'=>'active','email_verified_at'=>$now,
                    'session_version'=>1,'created_at'=>$now,'updated_at'=>$now,
                ]);
                $users[$label]=(int)$db->insertID();
            }

            $service->savePreferences($users['owner'],true,false);
            $prefs=$service->preferences($users['owner']);
            if((int)$prefs['support_replies_in_app']!==1 || (int)$prefs['support_replies_email']!==0){
                throw new RuntimeException('Notification preferences were not persisted.');
            }

            $db->table('platform_notifications')->insert([
                'user_id'=>$users['owner'],'notification_type'=>'support.case.reply',
                'title_key'=>'support_reply_title','body_key'=>'support_reply_body',
                'resource_type'=>'service_request','resource_id'=>987654321,
                'created_at'=>$now,'read_at'=>null,
            ]);
            $notificationIds[]=(int)$db->insertID();

            $list=$service->listForUser($users['owner']);
            if(count($list['items'])!==1 || (int)$list['unread_count']!==1){
                throw new RuntimeException('Owner could not list their unread notification.');
            }
            if($service->listForUser($users['other'])['items']!==[]){
                throw new RuntimeException('A different user could see another user notification.');
            }
            $service->markRead($users['other'],$notificationIds[0]);
            if((int)$service->listForUser($users['owner'])['unread_count']!==1){
                throw new RuntimeException('A different user changed the notification read state.');
            }
            $service->markRead($users['owner'],$notificationIds[0]);
            if((int)$service->listForUser($users['owner'])['unread_count']!==0){
                throw new RuntimeException('Owner could not mark their notification as read.');
            }

            $service->notifySupportReply($users['owner'],987654321,987654321,$now);
            $outbox=$db->table('platform_notification_outbox')->where('event_key','support-reply-987654321')->get()->getRowArray();
            if($outbox!==null){
                // The deterministic event above is only expected in a clean CI database.
                throw new RuntimeException('Unexpected notification outbox event collision.');
            }

            CLI::write('Notification smoke passed: per-user visibility, read ownership and preference persistence.','green');
        } catch(Throwable $e) {
            CLI::error($e->getMessage());
            throw $e;
        } finally {
            if($notificationIds!==[]) $db->table('platform_notifications')->whereIn('id',$notificationIds)->delete();
            if($users!==[]){
                $db->table('platform_notification_preferences')->whereIn('user_id',array_values($users))->delete();
                $db->table('platform_notifications')->whereIn('user_id',array_values($users))->delete();
                $db->table('platform_notification_outbox')->whereIn('recipient_user_id',array_values($users))->delete();
                $db->table('platform_users')->whereIn('id',array_values($users))->delete();
            }
        }
    }
}
