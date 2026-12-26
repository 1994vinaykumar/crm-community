<?php
declare(strict_types=1);

function seed_demo(): void {
    if (!demo() || installed()) return;
    atomic(function(){
        if (installed()) return;
        setting_set('brand_name','Harbor Studio');
        setting_set('timezone','Asia/Kolkata');
        $hash=password_hash(bin2hex(random_bytes(24)),PASSWORD_DEFAULT);
        create_user('Alex Morgan','alex@example.test',$hash,'admin');
        create_user('Priya Shah','priya@example.test',$hash,'agent');
        create_user('Evan Lee','evan@example.test',$hash,'agent');
        query("INSERT INTO wa_numbers(label,phone,remote_id) VALUES('Studio enquiries','12025550199','101')");
        query("INSERT INTO pipelines(name) VALUES('Partnerships')");
        $rows=[
            ['Maya Chen','Brand identity','qualified','hot','Could we meet on Thursday to go over the brand direction?','Yes, we have time in the afternoon. What works for you?','Would 3 pm work for the design team?'],
            ['Arjun Rao','Website refresh','new','warm','Hi, could I see your web design portfolio?'],
            ['Elena Ramos','Packaging','quoted','hot','Could you send a quote for three packaging concepts?','Just sent the estimate. Happy to walk through it.'],
            ['Ben Morris','Illustration','contacted','warm','We need a set of illustrations for our next issue.'],
            ['Zara Khan','Brand identity','won','hot','We are ready to move ahead.'],
            ['Theo Wilson','Product photos','new','warm','Are you available for a shoot in March?'],
            ['Amara Ellis','Product photos','paying','warm','Finance has the invoice, thank you!'],
            ['Nora Park','Web design','lost','cold','We are postponing the launch for now.'],
            ['Amir Silva','Illustration','quoted','warm','Please share an updated quote for our catalogue.'],
            ['Riya Kapoor','Brand identity','qualified','hot','Can we see your previous work?']
        ];
        foreach($rows as $i=>$row) {
            [$name,$topic,$stage,$score]=$row;
            $t=time()-120-$i*1860;
            $id=add_lead(['name'=>$name,'phone'=>'+120255501'.sprintf('%02d',$i),'source'=>'whatsapp',
                'assigned_to'=>2+$i%2,'destination'=>$topic,'score'=>$score,'tags'=>$i%2?'referral':'studio,priority',
                'pipeline_id'=>$i===3?2:1],null,1,gmdate('Y-m-d H:i:s',$t-240));
            foreach (array_slice($row,4) as $j=>$body) {
                query('INSERT INTO messages(lead_id,dir,body,status,created_at) VALUES(?,?,?,?,?)',
                    [$id,$j%2?'out':'in',$body,$j%2?'read':'received',gmdate('Y-m-d H:i:s',$t-240+$j*120)]);
            }
            query('UPDATE leads SET stage=?,last_in_at=?,updated_at=?,followup_at=? WHERE id=?',
                [$stage,gmdate('Y-m-d H:i:s',$t),gmdate('Y-m-d H:i:s',$t),$i<4?gmdate('Y-m-d H:i:s',time()+($i-1)*5400):null,$id]);
        }
    });
}
