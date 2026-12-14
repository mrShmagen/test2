<?php
// This view is included only by the authenticated admin page.
require_once __DIR__.'/seasonal_calendar.php';
if(!isset($db)||!pv_holiday_admin_allowed($db)){http_response_code(403);exit('Доступ запрещён.');}
if($_SERVER['REQUEST_METHOD']==='POST'&&isset($_POST['holiday_action'])){
    if(!pv_same_origin()||!pv_csrf_valid()){http_response_code(403);exit('Обновите страницу.');}
    try {
        $action=$_POST['holiday_action'];
        $id=$_POST['holiday_id']??'';
        $data=pv_holiday_load($db);
        if(!$data['available']) throw new RuntimeException('Календарь временно недоступен.');
        if($action==='master'){
            pv_holiday_save($db,'master',isset($_POST['enabled']));
        }elseif($action==='save'){
            if($id==='new'){
                if(count($data['events'])>=40) throw new InvalidArgumentException('Максимум 40 праздников.');
                $id='custom_'.bin2hex(random_bytes(8));
            }elseif(!is_string($id)||!isset($data['events'][$id])){
                throw new InvalidArgumentException('Праздник не найден.');
            }
            $v=pv_holiday_validate(array_merge($_POST,['enabled'=>isset($_POST['enabled'])?1:0]));
            pv_holiday_save($db,$id,$v);
        }elseif($action==='reset'||$action==='delete'){
            if(!is_string($id)||!isset($data['events'][$id])) throw new InvalidArgumentException('Праздник не найден.');
            $builtin=isset(pv_holiday_defaults()[$id]);
            if(($action==='reset')!==$builtin) throw new InvalidArgumentException('Недопустимое действие.');
            $s=mysqli_prepare($db,'DELETE FROM pv_holiday_calendar WHERE event_id=?');
            if(!$s) throw new RuntimeException('Не удалось изменить календарь.');
            mysqli_stmt_bind_param($s,'s',$id);$ok=mysqli_stmt_execute($s);mysqli_stmt_close($s);
            if(!$ok) throw new RuntimeException('Не удалось изменить календарь.');
        }else throw new InvalidArgumentException('Неизвестное действие.');
        $_SESSION['pv_holiday_saved']=true;
        header('Location: admin.php?tab=holidays');exit;
    }catch(InvalidArgumentException $e){$error=$e->getMessage();}
    catch(Throwable $e){error_log('Pivland: holiday admin save failed');$error='Не удалось сохранить календарь. Проверьте доступ к базе данных.';}
}
if(!empty($_SESSION['pv_holiday_saved'])){$message='Праздничное оформление сохранено.';unset($_SESSION['pv_holiday_saved']);}
$pvHolidayAdminData=pv_holiday_load($db);
