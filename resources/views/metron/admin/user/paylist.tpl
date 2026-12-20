{include file='admin/main.tpl'}


<main class="content">
    <div class="content-header ui-content-header">
        <div class="container">
            <h1 class="content-heading">订单列表</h1>
        </div>
    </div>
    <div class="container">
        <div class="col-lg-12 col-md-12">
            <section class="content-inner margin-top-no">

                <div class="card">
                    <div class="card-main">
                        <div class="card-inner">
                            <dl class="ad-metrics ad-income">
                                <div><dt>今日流水</dt><dd>¥{$user->calIncome("today")}</dd></div>
                                <div><dt>昨日流水</dt><dd>¥{$user->calIncome("yesterday")}</dd></div>
                                <div><dt>本月流水</dt><dd>¥{$user->calIncome("this month")}</dd></div>
                                <div><dt>上月流水</dt><dd>¥{$user->calIncome("last month")}</dd></div>
                                <div><dt>累计流水</dt><dd>¥{$user->calIncome("total")}</dd></div>
                            </dl>
                            {include file='table/checkbox.tpl'}
                        </div>
                    </div>
                </div>

                <div class="table-responsive">
                    {include file='table/table.tpl'}
                </div>
        </div>
    </div>
</main>


{include file='admin/footer.tpl'}

<script>
    {include file='table/js_1.tpl'}

    $(document).ready(function () {
        {include file='table/js_2.tpl'}
    });
</script>
